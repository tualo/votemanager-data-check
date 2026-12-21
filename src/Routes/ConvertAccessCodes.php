<?php

namespace Tualo\Office\VoteManagerDataCheck\Routes;

use InvalidArgumentException;
use RuntimeException;
use Throwable;
use Tualo\Office\Basic\Route;
use Tualo\Office\Basic\RouteWrapper;
use Tualo\Office\Basic\TualoApplication as App;

class ConvertAccessCodes extends RouteWrapper
{
    public static function scope(): string
    {
        return 'votemanager-data-check.convert-access-codes';
    }

    public static function register()
    {
        Route::add('/votemanager-data-check/convert-access-codes', static function (): void {
            App::contenttype('application/json');
            header('Cache-Control: no-store');
            App::result('success', false);

            if (($_SERVER['HTTP_X_DATA_CHECK_MIGRATION'] ?? '') !== '1') {
                http_response_code(403);
                App::result('msg', 'Der Header X-Data-Check-Migration: 1 ist erforderlich.');
                return;
            }

            try {
                $db = App::get('session')->getDB()?->mysqli
                    ?? throw new RuntimeException('Mandantendatenbank nicht verfügbar.');
                App::result('converted', self::convert($db));
                App::result('success', true);
            } catch (InvalidArgumentException $e) {
                http_response_code(422);
                App::result('msg', $e->getMessage());
            } catch (Throwable $e) {
                App::logger('VoteManagerDataCheck')->error('Zugangscode-Migration fehlgeschlagen.', [
                    'type' => $e::class,
                    'code' => $e->getCode(),
                ]);
                http_response_code(500);
                App::result('msg', 'Die Zugangscodes konnten nicht migriert werden.');
            }
        }, ['post'], true, [], self::scope());
    }

    public static function convert(\mysqli $db): int
    {
        if (!$db->begin_transaction()) {
            throw new RuntimeException('Could not start access code migration');
        }

        try {
            $rows = $db->query('select company_id, pwgen_hash from vm_access_codes
                where coalesce(converted, 0) = 0 and pwgen_hash is not null
                  and octet_length(pwgen_hash) > 0
                order by company_id for update');
            if (!$rows instanceof \mysqli_result) {
                throw new RuntimeException('Could not read access codes');
            }

            $converted = 0;
            foreach ($rows as $row) {
                $value = $row['pwgen_hash'];
                if (password_get_info($value)['algo'] !== null
                    || preg_match('~^\$2[aby]\$\d{2}\$[./A-Za-z0-9]{53}$~D', $value) === 1) {
                    continue;
                }
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    throw new InvalidArgumentException('Ein Zugangspasswort ist für bcrypt ungeeignet. Es wurde nichts geändert.');
                }

                if ($db->execute_query('update vm_access_codes set pwgen_hash = ?, converted = 1 where company_id = ?', [
                    password_hash($value, PASSWORD_BCRYPT, ['cost' => 10]),
                    $row['company_id'],
                ]) !== true || $db->affected_rows !== 1) {
                    throw new RuntimeException('Could not update access code');
                }
                $converted++;
            }
            if (!$db->commit()) {
                throw new RuntimeException('Could not commit access code migration');
            }
            return $converted;
        } catch (Throwable $e) {
            if (!$db->rollback()) {
                throw new RuntimeException('Could not roll back access code migration', 0, $e);
            }
            throw $e;
        }
    }
}
