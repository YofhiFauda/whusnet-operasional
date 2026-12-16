<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * ADHOC-386 — identitas role kolektor & PIC gudang wajib lewat
 * Role::COLLECTOR_CODES / Role::PIC_GUDANG_CODES (dan helper User-nya).
 * Literal `hasRole('kolektor')` / `code === 'pic_gudang'` membuat role
 * gabungan `pic_gudang_kolektor` diam-diam ketinggalan di titik itu.
 *
 * Literal yang merupakan kode feature/permission (`kolektor.pay`),
 * purpose token, atau enum tidak dicocokkan pola di bawah.
 */
class RoleIdentitasTidakHardcodeTest extends TestCase
{
    /**
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private function findViolations(array $patterns): array
    {
        $violations = [];
        $roots = [app_path(), resource_path('views')];

        foreach ($roots as $root) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
            foreach ($files as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $path = $file->getPathname();
                if (str_ends_with(str_replace('\\', '/', $path), 'app/Models/Role.php')) {
                    continue;
                }

                foreach (file($path) as $lineNumber => $line) {
                    $trimmed = ltrim($line);
                    if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
                        continue;
                    }
                    foreach ($patterns as $pattern) {
                        if (preg_match($pattern, $line)) {
                            $violations[] = str_replace(base_path().'/', '', $path).':'.($lineNumber + 1).'  '.trim($line);
                        }
                    }
                }
            }
        }

        return $violations;
    }

    /** @return list<string> */
    private function patternsFor(string $code): array
    {
        $q = "'".$code."'";

        return [
            '/hasRole\(\s*'.$q.'/',
            '/hasRole\(\s*\[[^\]]*'.$q.'/',
            "/'(code|name)'\s*,\s*".$q.'/',
            '/code\s*[!=]==?\s*'.$q.'/',
            '/'.$q.'\s*[!=]==?\s*\$\w*[Rr]ole/',
            "/whereIn\(\s*'code'\s*,\s*\[[^\]]*".$q.'/',
            "/whereIn\(\s*'code'\s*,\s*array_merge\(\s*\[[^\]]*".$q.'/',
            '/\$\w*RoleCode\s*[!=]==?\s*'.$q.'/',
        ];
    }

    #[Test]
    public function tidak_ada_literal_identitas_role_kolektor(): void
    {
        $violations = $this->findViolations($this->patternsFor('kolektor'));

        $this->assertSame([], $violations, "Pakai User::isCollector()/collectors() atau Role::COLLECTOR_CODES:\n".implode("\n", $violations));
    }

    #[Test]
    public function tidak_ada_literal_identitas_role_pic_gudang(): void
    {
        $violations = $this->findViolations($this->patternsFor('pic_gudang'));

        $this->assertSame([], $violations, "Pakai User::isPicGudangRole() atau Role::PIC_GUDANG_CODES:\n".implode("\n", $violations));
    }
}
