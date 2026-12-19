<?php

require_once 'tests/units/Base.php';

use KanboardTests\units\Base;
use const Kanboard\Plugin\Kensho\Schema\VERSION;

final class SchemaReplayTest extends Base
{
    public function testRerunningEveryVersionOnAMigratedSchemaIsANoOp(): void
    {
        require_once __DIR__.'/../Schema/'.ucfirst(DB_DRIVER).'.php';
        $db = $this->container['db'];
        $pdo = $db->getConnection();
        $this->container['userMetadataModel']->save(1, ['kensho_profile' => '{"old":true}']);
        $migrate = static function () use ($pdo): void {
            for ($version = 1; $version <= VERSION; $version++) {
                ('Kanboard\Plugin\Kensho\Schema\version_'.$version)($pdo);
            }
        };
        $migrate();
        $this->assertSame(1, $pdo->exec("UPDATE kensho_profiles SET profile = '{}'"));

        // A second first request can start at version zero before the first one commits.
        $migrate();

        $this->assertSame('{}', $db->table('kensho_profiles')->findOneColumn('profile'));
    }
}
