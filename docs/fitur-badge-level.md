# Badge Level

Badge adalah identitas visual yang diturunkan langsung dari level pemain. Badge **tidak disimpan di database** dan tidak bisa diberikan manual, sehingga selalu sinkron dengan EXP/level.

## Model

**5 keluarga × 3 bintang = 15 badge**, dipetakan ke 15 title yang sudah ada di `LevelingService`.

| Keluarga | Bintang | Level | Title | Total EXP | Warna |
|---|---:|---:|---|---:|---|
| Pemula | ★ | 1 | Novice | 0 | `#5eead4` |
| Pemula | ★★ | 5 | Apprentice | 4.184 | `#5eead4` |
| Pemula | ★★★ | 10 | Journeyman | 10.160 | `#5eead4` |
| Advance | ★ | 15 | Adept | 17.088 | `#93c5fd` |
| Advance | ★★ | 20 | Skilled | 25.119 | `#93c5fd` |
| Advance | ★★★ | 25 | Expert | 34.429 | `#93c5fd` |
| Mahir | ★ | 30 | Specialist | 45.222 | `#c4b5fd` |
| Mahir | ★★ | 35 | Elite | 57.733 | `#c4b5fd` |
| Mahir | ★★★ | 40 | Master | 72.237 | `#c4b5fd` |
| Ahli | ★ | 50 | Grandmaster | 108.544 | `#fcd34d` |
| Ahli | ★★ | 60 | Champion | 157.336 | `#fcd34d` |
| Ahli | ★★★ | 70 | Hero | 222.909 | `#fcd34d` |
| Legenda | ★ | 80 | Legend | 311.034 | `#f9a8d4` |
| Legenda | ★★ | 90 | Mythic | 429.468 | `#f9a8d4` |
| Legenda | ★★★ | 100 | Transcendent | 588.631 | `#f9a8d4` |

Contoh tampilan: **Pemula ★★** dengan subtitle `Apprentice`.

## Perilaku

- Badge naik otomatis saat level melewati ambang berikutnya.
- Label utama memakai bahasa Indonesia (`Pemula`, `Advance`, `Mahir`, `Ahli`, `Legenda`).
- Subtitle memakai title Inggris yang sudah ada agar konsisten dengan sistem lama.
- Level di antara dua ambang tetap memakai badge terakhir, misalnya level 12 masih **Pemula ★★★**.
- Pada level 100 badge berhenti di **Legenda ★★★** dan tidak punya badge berikutnya.

## Implementasi

- `App\Services\LevelingService::badgeForLevel(int $level)` mengembalikan:
  - `key`, `family`, `tier`, `stars`, `label`, `title`, `color`, `icon`, `level`, `is_max`
  - `next`: level/family/stars/label/title/exp badge berikutnya (atau `null` di level 100)
- `LevelingService::progress()` sekarang menyertakan `badge`, jadi semua payload yang sudah memakai `progress()` otomatis mendapatkannya:
  - `HandleInertiaRequests` → `auth.user.level_progress.badge` (navbar)
  - `ProfileController` → `user.level_progress.badge` (profil publik & dashboard profil)
- Komponen frontend:
  - `resources/js/Components/LevelBadge.vue` — chip badge lengkap (emblem + keluarga + bintang + title)
  - `resources/js/Components/LevelEmblem.vue` — emblem besar untuk area profil (default 56px, bisa diatur lewat prop `size`)
  - props `LevelBadge`: `badge`, `size` (`xs|sm|md|lg`), `showTitle`, `showNext`, `compact`
  - emblem SVG per keluarga: `public/images/badges/{pemula,advance,mahir,ahli,legenda}.svg`
  - jika gambar gagal dimuat, kedua komponen otomatis kembali memakai ikon karakter lama
- Titik tampilan:
  - Profil publik `Pages/Profile/Show.vue` — emblem 64px di kanan EXP bar
  - Config skin `Components/ProfileSkins/ConfigSkinRenderer.vue` — emblem 52px di area identitas
  - Project skin (iframe) — payload `dooptech:profile-skin-data` menyertakan `badge` dan `badgeImage`
  - Dashboard profil `Pages/Profile/Edit.vue` — emblem 56px di kanan EXP bar
  - Navbar `Components/UserNavbar.vue` — emblem menggantikan ikon person di tombol Profile
  - Leaderboard `Components/Dashboard/LeaderboardSection.vue` — emblem kecil di samping level, menggantikan simbol rank lama
  - Mapping path gambar: `resources/js/Utils/levelBadge.js`

## Catatan

- Leaderboard memakai emblem kecil (14–16px) di samping level agar tetap ringkas.
- Preview skin (`ProfileSkinPreviewPayload`) juga menyertakan `badge` dan `badge_image`.
- Tidak ada migrasi database untuk fitur ini.
