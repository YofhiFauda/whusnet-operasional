# Master Region (Point of Presence / Region)

`Pop` = struktur hierarki 3 level (Pusat → Region → POP) yang jadi tulang punggung 2 hal: **scope RBAC** (siapa boleh lihat data Region mana, lihat [docs/rbac](../../rbac/README.md)) dan **penomoran identitas pelanggan** (REQ ID → CID, lihat [docs/master/distribution](../distribution/README.md) untuk peran Distribusi di dalamnya).

## Dokumen

| Dokumen | Isi |
|---------|-----|
| [business-logic.md](business-logic.md) | Hierarki 3 level, aturan kode unik, generate REQ ID & CID, resolve display ID per status, **halaman mana pakai Region vs POP** |
| [flowchart.md](flowchart.md) | Alur create/edit Region (cegah circular parent), alur generate registration number, alur generate CID |
| [user-flow.md](user-flow.md) | Langkah Owner/Admin kelola Region |
| [database-schema.md](database-schema.md) | Tabel `pops`, `pop_sequences` |
| [bug.md](bug.md) | ✅ Fixed: gap POP gak pernah terhubung ke pelanggan — sekarang ada `customers.mini_pop_id` + modal assignment |
| [archive/](archive/) | Spesifikasi awal (`spesifikasi-pop-distribusi-cid.md`) + analisa historis + dokumen lama yang field-nya gak sesuai kode aktual |

## Konsep Inti

```
Pop (self-referencing parent_id, 3 level)
├── type=pusat    (level tertinggi, biasanya 1 row, representasi ISP)
│   └── type=cabang    (Region, punya cid_prefix & registration_prefix sendiri)
│       └── type=mini_pop  (turunan region, pop_code = cid_prefix + segmen mini)
│
├── sequences (PopSequence: registration & cid, per-Region counter anti-race-condition)
└── distributions (lihat docs/master/distribution)
```

- **`code`** — kode internal unik (bebas format), dipakai identifikasi umum.
- **`pop_code`** — kode terstruktur (`[A-Z0-9]+(-[A-Z0-9]+)*`), dipakai resolve segmen "POP" di CID (lihat [business-logic.md](business-logic.md)).
- **`registration_prefix`** — prefix REQ ID pelanggan baru, e.g. `RQ`.
- **`cid_prefix`** — huruf kode Region di CID final, e.g. `D` untuk Jetis.

## Aktor & Permission

| Aksi | Permission |
|------|-----------|
| Lihat daftar/detail Region | `pops.view` |
| Tambah, edit, toggle status Region | `pops.create\|pops.update` (OR — form create & edit share middleware yang sama) |

## File Kode Terkait

| Area | File |
|------|------|
| Model | `app/Models/Pop.php`, `PopSequence.php` |
| Controller | `app/Http/Controllers/Master/PopController.php` |
| View | `resources/views/master/pop/{index,create,edit,show}.blade.php` |
| Dipakai scope RBAC | `app/Services/EffectiveAccessService.php::resolvePopTree()` (lihat [docs/rbac/flowchart.md §4](../../rbac/flowchart.md#4-resolve-scope-pop-getallowedpopids)) |
| Dipakai generate ID pelanggan | `CustomerController::store()` (`generateRegistrationNumber()`); CID lewat `app/Services/CustomerCidService.php` (satu pintu, rumus `Pop::generateComplexCid()`) — lihat [business-logic.md §4](business-logic.md) |
| Assign POP & Distribusi ke pelanggan | `CustomerNetworkAssignmentController` (modal), `CustomerController::edit()/update()` + `resources/views/customers/edit.blade.php` (dropdown berantai, ADHOC-104/109/107); aturan hierarki & status pra-pemasangan di `NetworkAssignmentService` |
| Invariant hierarki & pindah Region | `app/Observers/CustomerObserver.php` (`updating()` / `updated()`), aturan tagihan di `app/Services/CustomerRelocationService.php` — lihat [business-logic.md §7a](business-logic.md#7a-pindah-pop-adhoc-104--adhoc-107-final-2026-09-29) |

## Routes

| Route | Method | Permission | Controller |
|-------|--------|------------|------------|
| `/master/pop` | GET | `pops.view` | `PopController@index` |
| `/master/pop/create`, `POST /master/pop` | GET/POST | `pops.create\|pops.update` | `PopController@create,store` |
| `/master/pop/{pop}` | GET | `pops.view` | `PopController@show` |
| `/master/pop/{pop}/edit`, `PUT /master/pop/{pop}` | GET/PUT | `pops.create\|pops.update` | `PopController@edit,update` |
| `POST /master/pop/{pop}/toggle` | POST | `pops.create\|pops.update` | `PopController@toggleStatus` |

---

**Last updated:** 2026-07-07
