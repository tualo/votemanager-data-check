<?php

namespace Tualo\Office\VoteManagerDataCheck\Pug;

use Tualo\Office\PUG\IPUGFunction;

class CheckAccess implements IPUGFunction
{
    public static function register(): array
    {
        return [
            'pug_name' => 'check_access',
            'function' => self::check(...),
        ];
    }

    /**
     * @return array{company_id: string, pwgen_user: string, pwgen_hash: string}|null
     */
    public static function check(\mysqli $db, string $login, bool $testMode): ?array
    {
        if (strlen($login) !== 13) {
            return null;
        }

        $username = substr($login, 0, 8);
        $password = substr($login, 8, 5);
        $row = $db->execute_query(
            'select a.company_id, a.pwgen_user, a.pwgen_hash from vm_access_codes a
             join vm_company_data c on c.id = a.company_id
             where a.pwgen_user = ? and a.pwgen_hash is not null
               and (? = 0 or c.is_test = 1)',
            [$username, (int) $testMode]
        )->fetch_assoc();

        if (
            $row === null
            || !is_string($row['pwgen_user'])
            || strlen($row['pwgen_user']) !== 8
            || !is_string($row['pwgen_hash'])
            || !password_verify($password, $row['pwgen_hash'])
        ) {
            return null;
        }

        return [
            'company_id' => $row['company_id'],
            'pwgen_user' => $row['pwgen_user'],
            'pwgen_hash' => $row['pwgen_hash'],
        ];
    }
}
