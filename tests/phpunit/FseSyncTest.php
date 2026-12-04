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

    /**
     * Le nettoyage lancé à chaque nouvelle version ne vide pas la corbeille :
     * un gabarit mis à la corbeille doit rester restaurable après une mise à jour.
     */
    public function test_version_cleanup_keeps_trashed_templates(): void
    {
        global $g2rd_option_store, $g2rd_get_posts_calls, $g2rd_get_posts_result, $g2rd_deleted_posts;
        unset($g2rd_option_store['g2rd_sync_version']);
        $g2rd_get_posts_calls  = [];
        $g2rd_get_posts_result = [(object) ['ID' => 7]];
        $g2rd_deleted_posts    = [];

        (new \G2RD\FseSync())->sync_fse_once();

        self::assertCount(1, $g2rd_get_posts_calls);
        self::assertSame(['auto-draft'], $g2rd_get_posts_calls[0]['post_status']);
        self::assertSame([7], $g2rd_deleted_posts);
        self::assertSame(\G2RD_THEME_VERSION, $g2rd_option_store['g2rd_sync_version']);
    }

    /**
     * Activer le thème ne supprime ni les gabarits personnalisés (publiés) ni
     * la corbeille : un aller-retour de thème ne doit rien effacer.
     */
    public function test_theme_switch_keeps_published_and_trashed_templates(): void
    {
        global $g2rd_get_posts_calls, $g2rd_get_posts_result, $g2rd_deleted_posts;
        $g2rd_get_posts_calls  = [];
        $g2rd_get_posts_result = [(object) ['ID' => 9]];
        $g2rd_deleted_posts    = [];

        (new \G2RD\FseSync())->sync_fse_templates();

        self::assertCount(1, $g2rd_get_posts_calls);
        self::assertSame(['auto-draft'], $g2rd_get_posts_calls[0]['post_status']);
        self::assertSame([9], $g2rd_deleted_posts);
    }
}
