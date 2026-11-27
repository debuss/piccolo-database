<?php declare(strict_types=1);

/*
 * Calls real procedures and functions of PostgreSQL, when PICCOLO_DATABASE_TEST_DSN is set (e.g. by the CI):
 *
 *  docker run -d -p 55432:5432 -e POSTGRES_PASSWORD=secret -e POSTGRES_DB=piccolo postgres:17-alpine
 *  PICCOLO_DATABASE_TEST_DSN='pgsql:host=127.0.0.1;port=55432;dbname=piccolo' PICCOLO_DATABASE_TEST_USER=postgres \
 *      PICCOLO_DATABASE_TEST_PASSWORD=secret composer test
 */

use Piccolo\Database\{ManagedConnection, ProcedureRunner};
use Piccolo\Database\Definition\DefinitionReader;
use StoredProcedures\Exception\{MultipleResultsException, ProcedureErrorException};
use StoredProcedures\SqlConnection;
use Tests\Fixtures\{CountCountries, CountryRow, FetchCountries, FetchCountryByIso, InsertCountry};

function postgreSql(): PDO
{
    return new PDO(
        (string)getenv('PICCOLO_DATABASE_TEST_DSN'),
        getenv('PICCOLO_DATABASE_TEST_USER') ?: null,
        getenv('PICCOLO_DATABASE_TEST_PASSWORD') ?: null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
}

beforeEach(function () {
    if (!getenv('PICCOLO_DATABASE_TEST_DSN')) {
        $this->markTestSkipped('PICCOLO_DATABASE_TEST_DSN is not set');
    }

    postgreSql()->exec(<<<'SQL'
        DROP TABLE IF EXISTS countries CASCADE;
        CREATE TABLE countries (id serial PRIMARY KEY, iso text UNIQUE NOT NULL, name text NOT NULL, continent text NOT NULL DEFAULT 'EU');
        INSERT INTO countries (iso, name) VALUES ('FR', 'France'), ('FI', 'Finland'), ('DE', 'Germany');

        CREATE OR REPLACE FUNCTION sp_fetch_country_by_iso(p_iso text) RETURNS TABLE (id int, iso text, name text)
            LANGUAGE sql AS $$ SELECT id, iso, name FROM countries WHERE iso = p_iso $$;

        CREATE OR REPLACE FUNCTION sp_fetch_countries(p_letter text, p_continent text, p_since date, p_limit int)
            RETURNS TABLE (id int, iso text, name text)
            LANGUAGE sql AS $$
                SELECT id, iso, name FROM countries
                WHERE name LIKE p_letter || '%' AND continent = p_continent
                ORDER BY id LIMIT p_limit
            $$;

        CREATE OR REPLACE FUNCTION sp_count_countries() RETURNS bigint
            LANGUAGE sql AS $$ SELECT count(*) FROM countries $$;

        CREATE OR REPLACE PROCEDURE sp_insert_country(p_iso text, p_name text, INOUT p_label text, OUT p_id int)
            LANGUAGE plpgsql AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM countries WHERE iso = p_iso) THEN
                    RAISE EXCEPTION 'The country % already exists', p_iso USING ERRCODE = 'P0001';
                END IF;
                INSERT INTO countries (iso, name) VALUES (p_iso, p_name) RETURNING id INTO p_id;
                p_label := p_name || ' (' || p_iso || ')';
            END $$;
        SQL);

    $this->runner = new ProcedureRunner(
        new ManagedConnection(static fn () => new SqlConnection(postgreSql())),
        new DefinitionReader('p_')
    );
});

test('maps the rows of a function to the row class', function () {
    $rows = $this->runner->all(new FetchCountries('F'));

    expect($rows)->toEqual([new CountryRow(1, 'FR', 'France'), new CountryRow(2, 'FI', 'Finland')])
        ->and($this->runner->single(new FetchCountryByIso('DE')))->toEqual(new CountryRow(3, 'DE', 'Germany'))
        ->and($this->runner->singleOrNull(new FetchCountryByIso('ZZ')))->toBeNull()
        ->and(fn () => $this->runner->single(new FetchCountries('F')))->toThrow(MultipleResultsException::class);
});

test('gives the value of a scalar function', function () {
    expect($this->runner->scalar(new CountCountries()))->toBe(3);
});

test('executes a procedure with its INOUT and OUT parameters', function () {
    $result = $this->runner->execute(new InsertCountry('SE', 'Sweden'));

    expect($result->getOutputValue('p_id'))->toBe(4)
        ->and($result->getOutputValue('p_label'))->toBe('Sweden (SE)')
        ->and($this->runner->scalar(new CountCountries()))->toBe(4);
});

test('reports the errors raised by the procedure', function () {
    $this->runner->execute(new InsertCountry('FR', 'France'));
})->throws(ProcedureErrorException::class, 'The country FR already exists');

test('rolls back the calls of a failed transaction', function () {
    expect(fn () => $this->runner->transaction(function (Piccolo\Database\ProcedureRunnerInterface $procedures) {
        $procedures->execute(new InsertCountry('SE', 'Sweden'));
        $procedures->execute(new InsertCountry('FR', 'France'));
    }))->toThrow(ProcedureErrorException::class);

    expect($this->runner->scalar(new CountCountries()))->toBe(3);
});

/**
 * Closes the connections of the other sessions, as a restart of the server or an idle timeout would.
 */
function terminateOtherConnections(): void
{
    postgreSql()->query(
        'SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = current_database() AND pid <> pg_backend_pid()'
    );
}

test('reconnects on the call following a lost connection', function () {
    $this->runner->scalar(new CountCountries());
    terminateOtherConnections();

    expect(fn () => $this->runner->scalar(new CountCountries()))->toThrow(StoredProcedures\Exception\ConnectionLostException::class)
        ->and($this->runner->scalar(new CountCountries()))->toBe(3);
});

test('checks the connection after a while without call, and reconnects instead of failing', function () {
    $now = 0.0;
    $runner = new ProcedureRunner(
        new ManagedConnection(static fn () => new SqlConnection(postgreSql()), pingAfter: 60, clock: static function () use (&$now): float {
            return $now;
        }),
        new DefinitionReader('p_')
    );

    $runner->scalar(new CountCountries());
    terminateOtherConnections();
    $now += 120;

    expect($runner->scalar(new CountCountries()))->toBe(3);
});
