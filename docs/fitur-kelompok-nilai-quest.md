# Kelompok nilai quest (quest grade groups)

Status: sudah diimplementasikan (2 Desember 2026).

## Ringkasan implementasi

- Skema: `quest_groups` + `quests.quest_group_id`.
- Perhitungan: `App\Services\Grading\QuestGradeAggregator`.
- Endpoint simpan kelompok: `PUT /admin/study-groups/{uuid}/quest-groups` (`groups.quest-groups.sync`).
- Integrasi: profil siswa, dashboard admin/mentor, daftar user, leaderboard kelas, performa peserta, dan rekap CSV.
- UI admin: panel "Kelompok nilai" di detail kelas dan pilihan kelompok di form quest.
- UI siswa: rincian kelompok pada kartu nilai per kelas di profil.

## Tujuan

Hasil quest dalam satu kelas dapat dikelompokkan, dan tiap kelompok punya bobot.
Nilai kelas seorang siswa = Σ (nilai kelompok × bobot kelompok).

Contoh: kelompok 1 (quest A, B, C) bobot 70%; kelompok 2 (quest D, E) bobot 30%.
Siswa mendapat 100 di kelompok 1 dan 0 di kelompok 2 → nilai kelas 70.

## Aturan

1. Kelompok bersifat **per kelas** (`study_groups`). Tiap kelas punya daftar kelompok dan bobotnya sendiri.
2. Bobot harus berjumlah 100 sebelum dianggap valid. UI menolak simpan jika total ≠ 100.
3. Nilai tiap kelompok = rata-rata nilai quest di kelompok itu; quest yang belum dikerjakan bernilai 0 (sama dengan aturan rata-rata yang berlaku sekarang).
4. Satu quest hanya boleh berada di satu kelompok.
4a. Hanya quest bertipe **main** yang boleh masuk kelompok nilai. Quest optional tidak bisa dikelompokkan (assignment lama otomatis dibersihkan).
5. Quest tanpa kelompok **tidak** masuk nilai kelas; ditampilkan terpisah sebagai "tanpa kelompok" agar guru sadar.
6. Jika kelas belum punya kelompok sama sekali, perhitungan kembali ke rata-rata datar seperti sekarang (kompatibel).
7. Nilai per quest (`submissions.grade`) tidak berubah. Nilai kelas dari kelompok adalah nilai turunan dan tidak disimpan per submission.
8. Nilai keseluruhan lintas kelas = rata-rata nilai kelas dari kelompok, ditimbang dengan jumlah quest tiap kelas. Jika tidak ada kelompok, hasilnya identik dengan rata-rata lama.
9. Nilai performa kelas = (kehadiran × bobot kehadiran) + (nilai quest × bobot quest), dengan bobot kehadiran dapat diatur per kelas (`study_groups.attendance_weight_percent`, default 30%). Bobot quest otomatis 100% − bobot kehadiran.

## Skema

```
quest_groups
  id
  study_group_id   FK study_groups, cascade
  name             string
  weight_percent   unsigned tinyint (0..100)
  sort_order       unsigned smallint default 0
  timestamps
  unique (study_group_id, name)

quests
  + quest_group_id  FK quest_groups, nullOnDelete
```

## Perhitungan

```
nilai_kelompok = Σ nilai_quest_di_kelompok / jumlah_quest_di_kelompok
nilai_kelas    = Σ (nilai_kelompok × bobot / 100)
nilai_total    = Σ (nilai_kelas × jumlah_quest_kelas) / Σ jumlah_quest_kelas
```

## UI

- Admin/mentor: panel "Kelompok nilai" di detail kelas (CRUD nama + bobot, indikator total bobot).
- Admin/mentor: pilihan kelompok di form quest (hanya untuk quest kelas).
- Mentor/admin: rincian nilai per kelompok di performa peserta kelas.
- Siswa: rincian nilai per kelompok + nilai kelas dari kelompok di profil.

## Di luar cakupan (tahap ini)

- Kelompok lintas kelas / template global.
- Mengubah bobot 30% kehadiran + 70% quest pada `performance_average` kelas.
- Menyimpan snapshot nilai historis.
