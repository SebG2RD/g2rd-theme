<?php
declare(strict_types=1);

namespace G2RD\Tests;

use PHPUnit\Framework\TestCase;

/**
 * FseSync ne doit jamais recopier les gabarits du thème en base : une copie
 * masque les mises à jour du fichier, et l'ancienne recopie (sans wp_slash)
 * abîmait les gabarits contenant des « \ ».
 */
final class FseSyncTest extends TestCase
{
    public function test_fse_sync_never_writes_template_posts(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 2) . '/classes/class-fse-sync.php');

        self::assertTrue(class_exists(\G2RD\FseSync::class));
        self::assertDoesNotMatchRegularExpression('/\bwp_(insert|update)_post\s*\(/', $source);
    }
}
