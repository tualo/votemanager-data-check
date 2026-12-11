<?php

namespace Tualo\Office\VoteManagerDataCheck\Commands;

use Garden\Cli\Args;
use Garden\Cli\Cli;
use RuntimeException;
use Tualo\Office\Basic\ICommandline;
use Tualo\Office\Basic\MYSQL\Database;
use Tualo\Office\Basic\PostCheck;
use Tualo\Office\Basic\Session;
use Tualo\Office\Basic\TualoApplication as App;
use Tualo\Office\PugTexts\Commands\Install as InstallPugTexts;
use Tualo\Office\Sass\Import as SassImport;

class Setup implements ICommandline
{
    public static function getCommandName(): string
    {
        return 'votemanager-data-check';
    }

    public static function setup(Cli $cli)
    {
        $cli->command(self::getCommandName())
            ->description('installs the data check tables, Pug templates, texts, SCSS and CMS page')
            ->opt('client', 'client to install into', true, 'string')
            ->opt('force', 'overwrite existing package templates and SCSS', false, 'boolean');
    }

    public static function run(Args $args)
    {
        $client = $args->getOpt('client');
        if (!is_string($client) || $client === '') {
            throw new RuntimeException('--client is required');
        }

        $_SERVER['REQUEST_URI'] = '';
        $_SERVER['REQUEST_METHOD'] = 'none';
        App::run();

        $sessionDb = App::get('session')->db;
        $result = $sessionDb->mysqli->execute_query(
            'select id db_name, username db_user, password db_pass, host db_host, port db_port
             from macc_clients where id = ?',
            [$client]
        );
        if (!$result instanceof \mysqli_result) {
            throw new RuntimeException('Could not look up the client');
        }
        $row = $result->fetch_assoc();
        if ($row === null) {
            throw new RuntimeException('Unknown client: ' . $client);
        }

        $db = Session::newDBByRow($row);
        try {
            self::install($db, (bool) $args->getOpt('force', false));
            PostCheck::formatPrintLn(['green'], 'VoteManager Data Check installed for ' . $client);
        } finally {
            $db->close();
        }
    }

    public static function install(Database $db, bool $force): void
    {
        $src = dirname(__DIR__);
        foreach (['ds_pug_templates', 'scss', 'tualocms_page'] as $table) {
            $db->execute("select 1 from $table limit 0")->unload();
        }
        $page = $db->direct("select tualocms_page from tualocms_page
            where path = '/datencheck' and tualocms_page <> 'vm-data-check' limit 1");
        if ($page !== []) {
        //    throw new RuntimeException('The CMS path /datencheck is already in use');
        }
        $files = glob($src . '/Templates/*.pug');
        if (!$files || !is_readable($src . '/scss/vm.data-check.scss')) {
        //    throw new RuntimeException('Data check templates or SCSS are missing');
        }
        InstallPugTexts::install($db);
        self::installSql($db, $src . '/sql/install/pug_texts.sql');
        self::installSql($db, $src . '/sql/install/ddl.sql');
        foreach ($files as $file) {
            $id = basename($file, '.pug');
            $template = self::read($file);
            $update = $force ? 'template = values(template)' : 'id = id';
            if ($db->mysqli->execute_query(
                "insert into ds_pug_templates (id, name, note, template) values (?, ?, ?, ?)
                 on duplicate key update $update",
                [$id, $id, $id, $template]
            ) !== true) {
                throw new RuntimeException('Could not install template: ' . $id);
            }
        }
        SassImport::import($force, $db, $src . '/scss', '');
        self::installSql($db, $src . '/sql/install/page.sql');
        self::installSql($db, $src . '/sql/install/view_vm_wg_wz_combies.sql');
        self::installSql($db, $src . '/sql/install/view_vm_wg_css.sql');

        self::installSql($db, $src . '/sql/install/view_vm_wg_wz_combies.ds.sql');
        self::installSql($db, $src . '/sql/install/view_vm_wg_css.ds.sql');
    }

    private static function installSql(Database $db, string $file): void
    {
        foreach ($db->explode_by_delimiter(self::read($file)) as $statement) {
            if (trim($statement) !== '' && $db->execute($statement) !== true) {
                throw new RuntimeException('Could not install ' . basename($file));
            }
        }
    }

    private static function read(string $path): string
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException('Could not read ' . $path);
        }
        return $content;
    }
}
