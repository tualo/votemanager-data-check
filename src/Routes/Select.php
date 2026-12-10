<?php

namespace Tualo\Office\VoteManagerDataCheck\Routes;

use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\Basic\Route as BasicRoute;
use Tualo\Office\Basic\IRoute;
use Tualo\Office\DS\DSTable;

class Select extends \Tualo\Office\Basic\RouteWrapper
{
    public static function scope(): string
    {
        return  'basic'; // 'votemanager.state';
    }

    public static function register()
    {
        BasicRoute::add('/tualocms/page/vm/select.css', function () {
            App::contenttype('text/css');
            try {
                $session = App::get('session');
                $db = $session->getDB();
                $css = [];
                $table = (new DSTable($db, 'view_vm_wg_css'))->filter(
                    'x',
                    '>',
                    1
                )->g();
                foreach ($table as $record) {
                    $css[] = 'select[name="wg"]' . ':has(> option[value="' . ($record['wg_id']) . '"]:checked) + select[name="wb"] {display: none;}';
                }
                App::body(implode("\n", $css));
                BasicRoute::$finished = true;
            } catch (\Exception $e) {
                App::result('msg', $e->getMessage());
            }
        }, ['get'], true, [], self::scope());
    }
}
