<?php

namespace Tests\Feature;

use PDO;
use PDOException;
use Tests\TestCase;

/** Optional owner-DDL QA, exclusively in an empty, explicitly supplied test database. */
class ClubhouseMenuImportNativeTest extends TestCase
{
    public function test_native_owner_sql_preserves_task_checks_and_tenant_source_constraints(): void
    {
        $dsn = getenv('CLUBUNIO_NATIVE_TEST_DSN');
        if (! $dsn) {
            $this->markTestSkipped('Provide an empty PostgreSQL *_test database via CLUBUNIO_NATIVE_TEST_DSN/USER/PASSWORD.');
        }
        $pdo = new PDO($dsn, getenv('CLUBUNIO_NATIVE_TEST_USER') ?: null, getenv('CLUBUNIO_NATIVE_TEST_PASSWORD') ?: null,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $name = $pdo->query('SELECT current_database()')->fetchColumn();
        $this->assertMatchesRegularExpression('/^clubunio_[a-z0-9_]*test$/D', $name, 'Native QA must never target an instance database');
        $this->assertFalse((bool) $pdo->query("SELECT to_regnamespace('clubora') IS NOT NULL")->fetchColumn(), 'Native QA needs an empty test database');
        $migration = require base_path('database/clubunio/2026_12_01_010010_clubhouse_menu_import.php');
        foreach (['enum', 'unrestricted', 'mixed'] as $mode) {
            $pdo->beginTransaction();
            try {
                $pdo->exec('CREATE SCHEMA clubora');
                $pdo->exec('CREATE TABLE clubora.tenants(id bigint PRIMARY KEY)');
                $pdo->exec('CREATE TABLE clubora.tenant_accounts(tenant_id bigint,account_id bigint,PRIMARY KEY(tenant_id,account_id))');
                $pdo->exec('CREATE TABLE clubora.clubhouse_menus(id bigint PRIMARY KEY,tenant_id bigint NOT NULL,UNIQUE(tenant_id,id))');
                $pdo->exec('CREATE TABLE clubora.tenant_ai_usage(task text NOT NULL,mode text NOT NULL)');
                if ($mode === 'enum') {
                    $pdo->exec("ALTER TABLE clubora.tenant_ai_usage ADD CONSTRAINT native_task CHECK(task IN ('training','native_custom')) NOT VALID");
                } elseif ($mode === 'mixed') {
                    $pdo->exec("ALTER TABLE clubora.tenant_ai_usage ADD CONSTRAINT native_mixed CHECK(task <> 'clubhouse' OR mode = 'own')");
                }
                $pdo->exec("INSERT INTO clubora.tenant_ai_usage VALUES ('native_custom','own')");
                if ($mode === 'mixed') {
                    try {
                        $pdo->exec($migration->sql());
                        $this->fail('Mixed task check was silently replaced');
                    } catch (PDOException $error) {
                        $this->assertStringContainsString('Mixed tenant_ai_usage task check', $error->getMessage());
                    }

                    continue;
                }
                $pdo->exec($migration->sql());
                $pdo->exec("INSERT INTO clubora.tenant_ai_usage VALUES ('clubhouse','own'),('native_custom','own')");
                $this->assertSame(3, (int) $pdo->query('SELECT count(*) FROM clubora.tenant_ai_usage')->fetchColumn());
                if ($mode === 'enum') {
                    $this->assertFalse((bool) $pdo->query("SELECT convalidated FROM pg_constraint WHERE conrelid='clubora.tenant_ai_usage'::regclass AND conname='native_task'")->fetchColumn());
                    $pdo->exec('SAVEPOINT invalid_task');
                    try {
                        $pdo->exec("INSERT INTO clubora.tenant_ai_usage VALUES ('not_allowed','own')");
                        $this->fail('Native enum constraint lost');
                    } catch (PDOException $error) {
                        $this->assertSame('23514', $error->getCode());
                        $pdo->exec('ROLLBACK TO SAVEPOINT invalid_task');
                    }
                }
                $pdo->exec('INSERT INTO clubora.tenants VALUES(71),(72)');
                $pdo->exec('INSERT INTO clubora.tenant_accounts VALUES(71,1),(72,2)');
                $pdo->exec('INSERT INTO clubora.clubhouse_menus VALUES(5,71,NULL)');
                $source = "INSERT INTO clubora.clubhouse_menu_imports(tenant_id,menu_id,actor_id,revision,mime_type,size_bytes,sha256,original_name) VALUES(71,5,1,1,'application/pdf',10,repeat('a',64),'synthetic.pdf')";
                $pdo->exec($source);
                $pdo->exec('SAVEPOINT cross_tenant_source');
                try {
                    $pdo->exec(str_replace('VALUES(71,5,1,1', 'VALUES(72,5,2,1', $source));
                    $this->fail('Cross-tenant menu source accepted');
                } catch (PDOException $error) {
                    $this->assertSame('23503', $error->getCode());
                    $pdo->exec('ROLLBACK TO SAVEPOINT cross_tenant_source');
                }
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }
    }
}
