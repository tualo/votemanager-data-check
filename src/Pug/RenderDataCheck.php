<?php

namespace Tualo\Office\VoteManagerDataCheck\Pug;

use RuntimeException;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\PUG\IPUGFunction;
use Tualo\Office\PugTexts\Pug\Text;
use Tualo\Office\VoteManagerDataCheck\Workflow;

class RenderDataCheck implements IPUGFunction
{
    public static function register(): array
    {
        return [
            'pug_name' => 'vm_data_check',
            'function' => self::render(...),
        ];
    }

    public static function render(callable $checkAccess, bool $testMode): array
    {
        $db = App::get('session')->getDB();
        if ($db === null) {
            throw new RuntimeException('Data check tenant database is unavailable');
        }
        if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
            throw new RuntimeException('Data check session could not be opened');
        }

        header('Cache-Control: no-store');
        $key = 'vm_data_check:' . $db->dbname;
        $_SESSION[$key] ??= [];
        $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? $_POST : null;

        try {
            $view = (new Workflow($db->mysqli))->handle($post, $_SESSION[$key], $checkAccess, $testMode);
        } catch (\mysqli_sql_exception $e) {
            App::logger('VoteManagerDataCheck')->error('Data check database operation failed', ['code' => $e->getCode()]);
            $view = ['step' => 'unavailable', 'error' => 'vm/datacheck/unavailable/error-temporary'];
        }
        if ($view['error'] !== '') {
            $view['error'] = Text::get($view['error']);
        }
        return $view;
    }
}
class DataTestRenderDataCheck implements IPUGFunction
{
    public static function register(): array
    {
        return [
            'pug_name' => 'sbo',
            'function' => self::render(...),
        ];
    }

    public static function render(bool $test): int
    {
        return $test ? 1 : 0;
    }   
}