<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regresi layout Worksheet Ticketing di lebar 1024–1280:
 *
 * 1. Scroll horizontal di <main>: worksheet pakai margin negatif untuk
 *    mengimbangi padding <main>. Breakpoint `lg` sempat `-m-8` (32px) vs
 *    `lg:p-5` (20px) ⇒ worksheet 12px lebih lebar ⇒ <main> (overflow-y-auto
 *    ⇒ overflow-x ikut auto) menampilkan scrollbar horizontal.
 * 2. Toolbar antrean kepotong di rentang 520–680px panel antrean (form
 *    terbuka). Ambang container query harus 680px.
 * 3. Strip "Ticketing" memakai aria-hidden pada elemen yang masih memegang
 *    fokus ⇒ warning a11y. Harus `inert`.
 */
class TicketingWorksheetLayoutTest extends TestCase
{
    private const WORKSHEET_VIEW = 'resources/views/tickets/create.blade.php';

    private const APP_CSS = 'resources/css/app.css';

    private const LAYOUT_VIEW = 'resources/views/layouts/app.blade.php';

    #[Test]
    public function worksheet_negative_margin_matches_main_padding_at_every_breakpoint(): void
    {
        $layout = file_get_contents(base_path(self::LAYOUT_VIEW));
        $worksheet = file_get_contents(base_path(self::WORKSHEET_VIEW));

        // Padding <main> sumber kebenaran; margin worksheet harus identik per breakpoint.
        $this->assertStringContainsString("'p-4 sm:p-6 lg:p-5 xl:p-8'", $layout);
        $this->assertMatchesRegularExpression(
            '/class="relative -m-4 sm:-m-6 lg:-m-5 xl:-m-8 h-\[calc\(100dvh-4rem\)\]/',
            $worksheet,
        );
    }

    #[Test]
    public function queue_toolbar_stacks_below_680px_container_width(): void
    {
        $css = file_get_contents(base_path(self::APP_CSS));

        $this->assertStringContainsString('@container queue (max-width: 680px)', $css);
        $this->assertStringNotContainsString('@container queue (max-width: 520px)', $css);
    }

    #[Test]
    public function ticketing_strip_uses_inert_not_aria_hidden(): void
    {
        $worksheet = file_get_contents(base_path(self::WORKSHEET_VIEW));

        // Ambil blok tag button strip (sebelum atribut title) supaya tidak salah cocok dengan panel lain.
        $this->assertMatchesRegularExpression(
            '/@click="setFormOpen\(true\)"\s*\n\s*:inert="formOpen"/',
            $worksheet,
        );
        $this->assertDoesNotMatchRegularExpression(
            '/:aria-hidden="formOpen/',
            $worksheet,
        );
    }
}
