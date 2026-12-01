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

    public static function check(\mysqli $db, string $code, bool $testMode): ?string
    {
        if (!$testMode || !str_ends_with($code, '1')) {
            return null;
        }

        $hash = hash('sha256', $code);
        $row = $db->execute_query(
            'select a.company_id from vm_access_codes a
             join vm_company_data c on c.id = a.company_id
             where a.code_hash = unhex(?) and c.is_test = 1',
            [$hash]
        )->fetch_assoc();

        return $row === null ? null : $hash;
    }
}
