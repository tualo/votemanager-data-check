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
    private const BATCH_SIZE = 25;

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

            $after = $_POST['after'] ?? null;
            if ($after !== null && (!is_string($after) || !mb_check_encoding($after, 'UTF-8') || mb_strlen($after, 'UTF-8') > 64)) {
                http_response_code(400);
                App::result('msg', 'Ungültiger Fortsetzungspunkt.');
                return;
            }

            try {
                $db = App::get('session')->getDB()?->mysqli
                    ?? throw new RuntimeException('Mandantendatenbank nicht verfügbar.');
                foreach (self::convert($db, $after) as $key => $value) {
                    App::result($key, $value);
                }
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

    /** @return array{converted: int, next_after: ?string} */
    public static function convert(\mysqli $db, ?string $after = null): array
    {
        if (!$db->begin_transaction()) {
            throw new RuntimeException('Could not start access code migration');
        }

        try {
            $where = $after === null ? '' : 'where company_id > ?';
            $rows = $db->execute_query("select company_id, pwgen_hash, converted from vm_access_codes
                $where order by company_id limit ? for update",
                $after === null ? [self::BATCH_SIZE + 1] : [$after, self::BATCH_SIZE + 1]);
            if (!$rows instanceof \mysqli_result) {
                throw new RuntimeException('Could not read access codes');
            }

            $batch = $rows->fetch_all(MYSQLI_ASSOC);
            $nextAfter = null;
            if (count($batch) > self::BATCH_SIZE) {
                array_pop($batch);
                $nextAfter = $batch[array_key_last($batch)]['company_id'];
            }

            $converted = 0;
            foreach ($batch as $row) {
                $value = $row['pwgen_hash'];
                if ((int) $row['converted'] !== 0 || $value === null || $value === ''
                    || password_get_info($value)['algo'] !== null
                    || preg_match('~^\$2[aby]\$\d{2}\$[./A-Za-z0-9]{53}$~D', $value) === 1) {
                    continue;
                }
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    throw new InvalidArgumentException('Ein Zugangspasswort ist für bcrypt ungeeignet. Dieser Block wurde nicht gespeichert.');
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
            return ['converted' => $converted, 'next_after' => $nextAfter];
        } catch (Throwable $e) {
            if (!$db->rollback()) {
                throw new RuntimeException('Could not roll back access code migration', 0, $e);
            }
            throw $e;
        }
    }
}
