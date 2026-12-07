{{-- Batalkan verifikasi (rancangan-agent-penagih §7.2). Tampil hanya bila model
     mengizinkan — aturan yang sama ditegakkan ulang service di bawah kunci. --}}
@if ($deposit->unverifyBlocker() === null && $deposit->unverifyActorBlocker(auth()->user()) === null)
    <div x-data="{ open: false }" class="px-4 py-3 border-t border-border bg-amber-500/5 text-xs">
        <button type="button" @click="open = !open" class="font-medium text-amber-700 dark:text-amber-400 hover:underline cursor-pointer">Batalkan verifikasi (salah hitung)</button>
        <form action="{{ route('collector-deposits.unverify', $deposit->id) }}" method="POST" x-show="open" x-cloak class="mt-2 flex flex-col sm:flex-row gap-2"
              data-confirm="Batalkan hasil hitung setoran {{ $deposit->deposit_number }}? Setoran kembali Menunggu Verifikasi dan harus dihitung ulang.">
            @csrf
            <input type="text" name="unverify_reason" required maxlength="1000" placeholder="Alasan (wajib), misal: salah ketik uang fisik"
                   class="flex-1 text-xs px-2.5 py-1.5 border border-border rounded-lg bg-surface text-text-main focus:outline-none focus:border-amber-500">
            <button type="submit" class="bg-amber-600 hover:bg-amber-700 text-white text-xs font-medium py-1.5 px-4 rounded-lg transition-colors cursor-pointer shrink-0">Batalkan Verifikasi</button>
        </form>
    </div>
@endif
