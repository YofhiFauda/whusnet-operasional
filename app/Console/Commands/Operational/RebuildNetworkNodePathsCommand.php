<?php

namespace App\Console\Commands\Operational;

use App\Services\NetworkNodePathService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('network:rebuild-paths
                {--check : Hanya laporkan jumlah node yang kolom jalurnya tidak konsisten, tanpa menulis}')]
#[Description('Bangun ulang kolom turunan pohon network_nodes (path, depth, root_pop_id, path_label). Wajib dijalankan setelah node ditulis lewat DB::table() mentah (seeder/import massal); aman diulang.')]
class RebuildNetworkNodePathsCommand extends Command
{
    public function handle(NetworkNodePathService $paths): int
    {
        $check = (bool) $this->option('check');
        $result = $paths->rebuildAll(dryRun: $check);

        if ($check) {
            $this->line("Node tidak konsisten: {$result['changed']}. Node tanpa node puncak (orphan): {$result['orphans']}.");

            return $result['changed'] === 0 ? self::SUCCESS : self::FAILURE;
        }

        $this->info("Selesai. Baris diperbarui: {$result['changed']}. Node orphan (tersembunyi dari scope): {$result['orphans']}.");

        return self::SUCCESS;
    }
}
