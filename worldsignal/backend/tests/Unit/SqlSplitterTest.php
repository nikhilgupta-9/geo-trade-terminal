<?php

declare(strict_types=1);

namespace WorldSignal\Tests\Unit;

use WorldSignal\Database\Migrations\SqlSplitter;
use WorldSignal\Tests\TestCase;

final class SqlSplitterTest extends TestCase
{
    public function testSplitsOnSemicolonsOutsideQuotesAndComments(): void
    {
        $sql = <<<'SQL'
            -- header comment; with a semicolon
            CREATE TABLE a (id INT COMMENT 'it''s; fine');
            /* block; comment */
            INSERT INTO a VALUES (1); # trailing; comment
            INSERT INTO `we;ird` VALUES ("x;y", 'a\';b');
            SQL;

        $statements = SqlSplitter::split($sql);

        self::assertCount(3, $statements);
        self::assertStringStartsWith('CREATE TABLE a', $statements[0]);
        self::assertStringContainsString("'it''s; fine'", $statements[0]);
        self::assertSame('INSERT INTO a VALUES (1)', $statements[1]);
        self::assertStringContainsString('"x;y"', $statements[2]);
    }

    public function testRealMigrationsSplitIntoExpectedStatements(): void
    {
        $dir = __DIR__ . '/../../database/migrations';
        self::assertCount(3, SqlSplitter::split((string) file_get_contents($dir . '/0001_create_identity_tables.sql')));
        self::assertCount(3, SqlSplitter::split((string) file_get_contents($dir . '/0002_create_sessions_rate_limits_audit.sql')));
    }
}
