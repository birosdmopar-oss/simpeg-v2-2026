/**
 * Bentuk konfigurasi satu jenis tab riwayat Detail Pegawai (mesin riwayat FE, pemilik WS-1 setelah Sprint 0-2).
 * Satu berkas per jenis di `jenis/<slug>.ts` (default export `RiwayatJenisConfig`, nama berkas = slug `{jenis}` beku),
 * dimuat otomatis `registry.ts` lewat `import.meta.glob` — tidak ada daftar terpusat.
 *
 * Nama `field`/`column` = nama kolom DDL tabel riwayat (payload & respons API = kolom DDL, README kontrak).
 * Isian per jenis adalah titik awal; pemilik jenis menyempurnakannya bersama Definisi backend-nya (validasi, opsi,
 * lampiran). Field rujukan master (`ref`) mengambil opsi dari `GET master/{entity}/options`.
 */
import type { RoleCode } from '@/features/auth/types'

import type { AturanLampiran, JenisTab } from '../types'

import type { JenisUrut } from './riwayatUrut'

export type FieldType = 'text' | 'date' | 'number' | 'select' | 'textarea' | 'ref' | 'multiselect'

export interface FieldOption {
  value: string
  label: string
  /** Atribut tambahan opsi master (`extra`, MAKE-018), dibaca syarat `FieldCondition.opsi`. */
  extra?: Readonly<Record<string, string | null>>
}

/**
 * Syarat tampil sebuah isian dari nilai isian lain (pola aturan bersyarat Definisi, mis. bidang/jurusan pendidikan
 * hanya untuk jenjang di atas SMA). `in` / `notIn` = nilai (string) isian `field`.
 */
export interface FieldCondition {
  field: string
  in?: readonly string[]
  notIn?: readonly string[]
  /** CR-407: syarat dianggap terpenuhi selama isian `field` masih kosong (bawaan: tidak terpenuhi). */
  kosong?: boolean
  /** Nilai angka isian syarat ≥ min / ≤ max (mis. skema SKP menurut tahun). */
  min?: number
  max?: number
  /**
   * Bandingkan atribut `extra[opsi]` opsi TERPILIH di isian ref `field`, bukan nilainya (MAKE-018), mis. sub group
   * jabatan `need_satker` = '1'. Hanya dievaluasi untuk `when` filter opsi (perlu daftar opsi); `showWhen` tidak memakainya.
   * `field` WAJIB isian ref rantai berjenjang (ber-`dependsOn`/akar rantai) yang opsinya sudah dimuat sebelum isian
   * terfilter — rantai dimuat lebih dulu saat init; isian yang dimuat sendiri tidak dijamin siap.
   */
  opsi?: string
}

/**
 * Syarat tampil/wajib: satu syarat, atau gabungan jamak aditif MAKE-018 — `{ any: [...] }` (ATAU) / `{ all: [...] }` (DAN),
 * boleh bersarang, mis. `{ any: [{ field: 'jenis_jabatan', in: ['2'] }, { all: [{ field: 'jenis_jabatan', in: ['1', '3'] },
 * { field: 'id_satker', in: ['39'] }] }] }`. Syarat satuan membaca nilai isian TEKS (bukan multiselect). Daftar `any`/`all`
 * tidak boleh kosong (registry.spec menolaknya; bila terjadi: `any: []` = tidak pernah, `all: []` = selalu).
 */
export type SyaratTampil = FieldCondition | { any: readonly SyaratTampil[] } | { all: readonly SyaratTampil[] }

/** Satu filter opsi master dari nilai isian lain (`?<param>=<nilai isian field>`), opsional bersyarat `when` (MAKE-018). */
export interface FilterOpsi {
  param: string
  field: string
  when?: FieldCondition
}

/** Muat ulang isian multiselect saat Edit dari kolom teks baris (MAKE-018), mis. nama dipisah `***` (legacy jabatan). */
export interface LoadFromDef {
  kolom: string
  pemisah: string
  /** Pencocokan potongan teks ke opsi: `label` = nama opsi (tanpa beda huruf besar/kecil & spasi tepi). */
  cocokkan: 'label'
}

export interface FieldDef {
  /** Nama kolom DDL. */
  name: string
  label: string
  type: FieldType
  required?: boolean
  /** Opsi `select` (nilai kode kolom, mis. '1'/'2'). */
  options?: FieldOption[]
  /** Entity master untuk `ref` (key `master/{entity}/options`, mis. 'jenjang-pendidikan'). */
  entity?: string
  /** Panjang maksimum teks (default 255; textarea 1000) — ikuti panjang kolom DDL. */
  max?: number
  placeholder?: string
  /** CR-389 (U-49, aditif): isian NIP dipilih lewat pencarian nama atau NIP (`PegawaiPicker`); nilai tetap NIP. */
  pemilihPegawai?: boolean
  /** Lebar penuh (2 kolom) pada form. */
  wide?: boolean
  /** CR-389 (U-28): nilai ditampilkan bertitik ribuan di dialog Detail; isian form tetap angka polos. */
  ribuan?: boolean
  /**
   * CR-230 (aditif): isian `select` ditampilkan sebagai pilihan radio (`UiRadioGroup`) bila form ber-`appearance="v5"`.
   * Pilihan, nilai, dan validasi tetap sama dengan `select`.
   */
  kontrol?: 'radio'
  /**
   * Isian `ref` induk (sama dengan `MasterField::dependsOn` Definisi): opsi isian ini disaring `?parent=<nilai induk>`
   * dan dikosongkan saat induk berganti (dropdown berjenjang lewat `useCascadeOptions`).
   */
  dependsOn?: string
  /**
   * Isian hanya tampil (dan hanya wajib) bila syarat terpenuhi; isian tersembunyi dikirim kosong (= NULL). Validasi
   * yang mengikat tetap aturan bersyarat Definisi backend (422).
   */
  showWhen?: SyaratTampil
  /**
   * Wajib hanya bila syarat terpenuhi (aditif MAKE-018; bentuk sama dengan `showWhen`), untuk isian yang selalu tampil
   * tetapi wajibnya bersyarat. `required: true` tetap = selalu wajib (selama tampil).
   */
  requiredWhen?: SyaratTampil
  /**
   * Isian hitung: dikosongkan = dihitung server (mis. tanggal berakhir hukdis dari masa sanksi jenis). Form
   * menampilkan petunjuk ini di bawah isian.
   */
  hint?: string
  /**
   * Isian hitung yang dikosongkan saat pengguna mengubah salah satu isian ini (mis. tanggal berakhir hukdis saat TMT atau
   * jenis berganti), supaya server menghitung ulang — kecuali pengguna mengisinya lagi.
   */
  resetOn?: readonly string[]
  /** `ref`: induk tetap opsi master (`?parent=`), mis. sub-group jabatan fungsional = group 2 (legacy Diklat). */
  optionsParent?: string
  /**
   * `ref`/`multiselect`: opsi disaring nilai isian lain lewat filter master (`?<param>=<nilai isian>`), mis. diklat per
   * `jenis_diklat`. Bentuk tunggal (lama): opsi baru dimuat setelah isian pemicu terisi. Bentuk jamak (MAKE-018):
   * parameter yang isiannya kosong atau `when`-nya tidak terpenuhi tidak dikirim. Pemicu berubah → opsi dimuat ulang dan
   * nilai isian ini dikosongkan.
   */
  optionsFilter?: { param: string; field: string } | readonly FilterOpsi[]
  /**
   * `ref`/`multiselect`: sumber opsi kustom (MAKE-018) — path API (respons `[{id, nama, parent}]`) dari nilai form;
   * null = belum bisa dimuat (opsi kosong). Path berubah → dimuat ulang dan nilai dikosongkan. Menggantikan `entity`.
   * Nilai isian yang dirangkai ke path WAJIB di-`encodeURIComponent` (mis. `` `/x?satker=${encodeURIComponent(v.id_satker)}` ``).
   */
  optionsSource?: (values: Record<string, string>) => string | null
  /** `multiselect`: muat ulang nilai saat Edit dengan mencocokkan teks kolom baris ke opsi (MAKE-018). */
  loadFrom?: LoadFromDef
  /** `ref`: filter master tetap (`?<kolom>=<nilai>`), mis. jabatan JF tertentu `{ id_group_jabatan: '2' }` (AK SIASN). */
  optionsQuery?: Readonly<Record<string, string>>
  /** `ref`: dropdown dengan kotak cari (UiSelect `searchable`), mis. jabatan yang daftarnya panjang (CR-300). */
  searchable?: boolean
  /**
   * `ref` jabatan (CR-300): tombol "Tambah Jabatan" di samping dropdown bila Group Jabatan = Lain-lain (id 5) dan
   * pengguna Super Admin; dialog menyimpan lewat master `jabatan`, opsi dimuat ulang, jabatan baru langsung terpilih.
   * Isian group/sub group/satker dibaca dari form (nama field tetap `id_group_jabatan`, `id_sub_group_jabatan`, `id_satker`).
   */
  tambahJabatan?: boolean
  /** `ref`: opsi tambahan di akhir daftar master, mis. baris sistem LAIN-LAIN wilayah yang tidak ikut `options`. */
  extraOptions?: readonly FieldOption[]
  /** `text`: saran nilai dari nama master (`<datalist>`); nilai bebas tetap boleh (mis. bidang/instansi kursus). */
  suggestEntity?: string
  /**
   * Isian hitung di form (hanya-baca): nilainya dihitung dari isian lain setiap kali berubah, mis. nilai SKP 60% dan
   * kategori (legacy menghitungnya di peramban, `skp/form.php`). Hasil '' = kosong; `null` = tidak dihitung untuk nilai
   * ini (nilai tetap, isian bisa diisi), mis. periode SKP hanya dikunci untuk tahun 2022. `baris` = baris yang diedit
   * (null saat tambah), mis. AK Current (`jenis_ak` 1) tidak dihitung ulang. Saat Edit, hitung baru berjalan sesudah
   * pengguna mengubah isian — nilai tersimpan baris legacy tidak ditimpa saat form dibuka.
   */
  compute?: (values: Record<string, string>, baris: Readonly<Record<string, unknown>> | null) => string | null
  /** Batas atas angka yang bergantung isian lain (mis. nilai SKP maks 120 mulai 2021, 100 sebelumnya); null = tanpa batas. */
  batasAtas?: (values: Record<string, string>) => number | null
}

/** Angka bertitik ribuan, mis. 2700000 → "2.700.000"; teks bukan angka dikembalikan apa adanya. */
export function formatRibuan(nilai: string): string {
  const n = Number(nilai)
  return nilai.trim() === '' || Number.isNaN(n) ? nilai : n.toLocaleString('id-ID')
}

export interface ColumnDef {
  /** Nama kolom DDL pada baris respons. */
  key: string
  label: string
  /** `date` = "1 Januari 2026"; `ribuan` = "2.700.000" (CR-389); default teks apa adanya. */
  format?: 'date' | 'ribuan'
  /** Kolom berkode (mis. `jenis_alamat`): tampilkan label opsi, bukan kodenya. */
  options?: FieldOption[]
  /** CR-309: jenis nilai untuk urut kolom (`riwayatUrut.ts`); bawaan `date` bila `format: 'date'`, selain itu `text`. */
  sort?: JenisUrut
}

/** Berkas yang disimpan di kolom tabel riwayat (`berkas[<kolom>]`, `RiwayatDefinisi::kolomBerkas()`, MAKE-007). */
export interface BerkasKolomDef {
  kolom: string
  label: string
  wajib: boolean
  /** Wajib hanya bila syarat ini terpenuhi (salinan `kolomBerkasWajib()`). */
  wajibBila?: FieldCondition
  /** Batas & ekstensi (salinan AturanLampiran kolom itu); kosong = ikut pemanggil. */
  ekstensi?: string[]
}

/**
 * Pratinjau isian yang diisi server saat TAMBAH (`GET pegawai/{nip}/riwayat/{jenis}/pratinjau`, hook backend
 * `pratinjauTambah()`, MAKE-017). Dimuat saat form tambah dibuka dan saat isian `query` berubah.
 */
export interface PratinjauDef {
  /** Isian form yang dikirim sebagai query (mis. `tgl_pak` → masa kerja sampai tanggal PAK). */
  query: readonly string[]
  /** Isian form ← kunci pratinjau yang diisi otomatis selama isian masih kosong (mis. AK Lama). */
  isiOtomatis: Readonly<Record<string, string>>
  /** Baris tampilan hanya-baca (label + nilai dari hasil pratinjau). */
  tampil: readonly { label: string; nilai: (p: Readonly<Record<string, unknown>>) => string }[]
}

/** Aturan lampiran + label isian berkas. Kunci form/422 = `berkas.<id_riwayat>`. */
export interface LampiranDef extends Omit<AturanLampiran, 'batas_mb'> {
  label: string
  /** `wajib` hanya bila syarat ini terpenuhi (salinan `RiwayatDefinisi::lampiranWajib()`, mis. KTP bukan untuk kantor). */
  wajibBila?: FieldCondition
}

export interface RiwayatJenisConfig {
  /** Slug `{jenis}` (= nama berkas `jenis/<slug>.ts`). */
  jenis: JenisTab
  /** false = tab non-engine WS-2 (mis. `lkh`): datanya tidak lewat `riwayat/{jenis}`. */
  engine: boolean
  title: string
  subtitle: string
  /** Task Tech Spec pemilik jenis. */
  task: string
  /** Kata benda untuk tombol "Tambah …" dan judul dialog. */
  singular: string
  /** PK baris (`id_riwayat_*`) — dipakai untuk `{id}` dan `id_entri` lampiran. */
  primaryKey: string
  columns: ColumnDef[]
  /**
   * Kolom penamaan baris untuk label ⋮ "Aksi untuk …" dan judul dialog (CR-049 D-F12), digabung " — ". Bawaan = kolom
   * pertama `columns`.
   */
  labelKolom?: string[]
  fields: FieldDef[]
  /** Lampiran per kode `jenis_rwy`; kosong = jenis tanpa lampiran (atau belum ditetapkan Definisi-nya). */
  lampiran: LampiranDef[]
  /**
   * Role yang memilih status saat Edit (= `RiwayatDefinisi::rolePilihStatusSaatUbah()`, mis. KP/KGB role 1 ikut
   * legacy). Form edit role ini menampilkan isian `status` (Disetujui/Ditolak/Menunggu, bawaan Disetujui).
   */
  pilihStatusSaatUbah?: readonly RoleCode[]
  /**
   * Role yang tidak boleh MENGHAPUS baris berstatus Disetujui (salinan Definisi: `roleKunciHapusDisetujui()`, ditambah
   * UL_PEGAWAI bila `kunciBarisDisetujui()`). Item ⋮ "Hapus" baris itu tampil nonaktif (AGENTS.md §1.4); server tetap
   * menegakkan (403).
   */
  kunciHapusDisetujuiRole?: readonly RoleCode[]
  /** Role yang tidak boleh MENGUBAH baris berstatus Disetujui (UL_PEGAWAI bila `kunciBarisDisetujui()`); "Edit" nonaktif. */
  kunciUbahDisetujuiRole?: readonly RoleCode[]
  /** Jenis punya sub-resource anak (`keluarga`): item ⋮ "Anak" membuka KeluargaAnakDialog. */
  kelolaAnak?: boolean
  /**
   * Berkas kolom Definisi (`kolomBerkas()`, MAKE-008, mis. arsip SKP periodik): diunggah lewat form Edit
   * (`berkas[<kolom>]`), diunduh lewat item ⋮ "Berkas". Jenis tanpa isian tetapi ber-berkas kolom tetap punya Edit.
   */
  berkasKolom?: BerkasKolomDef[]
  /** Pratinjau isian turunan di form tambah (MAKE-017, mis. AK: jabatan, pangkat, masa kerja, AK kumulatif, AK lama). */
  pratinjau?: PratinjauDef
}

/**
 * Isian tampil menurut `showWhen` terhadap nilai form saat ini (tanpa `showWhen` = selalu tampil). Isian syarat yang
 * masih kosong = belum tampil (mis. bidang pendidikan baru muncul setelah jenjang dipilih).
 */
export function fieldVisible(field: FieldDef, values: Record<string, string | undefined>): boolean {
  return !field.showWhen || syaratTerpenuhi(field.showWhen, values)
}

/** Syarat tampil/wajib (satuan atau `any`/`all` bersarang) terpenuhi oleh nilai form. */
export function syaratTerpenuhi(syarat: SyaratTampil, values: Record<string, string | undefined>): boolean {
  if ('any' in syarat) return syarat.any.some((s) => syaratTerpenuhi(s, values))
  if ('all' in syarat) return syarat.all.every((s) => syaratTerpenuhi(s, values))
  return cocokKondisi(syarat, String(values[syarat.field] ?? ''))
}

/** Semua isian yang dibaca syarat (satuan atau `any`/`all` bersarang). */
export function fieldSyarat(syarat: SyaratTampil): string[] {
  if ('any' in syarat) return syarat.any.flatMap(fieldSyarat)
  if ('all' in syarat) return syarat.all.flatMap(fieldSyarat)
  return [syarat.field]
}

/** Isian wajib untuk nilai form saat ini (`required`, atau `requiredWhen` terpenuhi); tampil-tidaknya diperiksa terpisah. */
export function fieldWajib(field: FieldDef, values: Record<string, string | undefined>): boolean {
  return Boolean(field.required) || (field.requiredWhen !== undefined && syaratTerpenuhi(field.requiredWhen, values))
}

/** Syarat `cond` terpenuhi oleh nilai `nilai` (nilai isian, atau atribut opsi untuk `cond.opsi`); kosong = tidak, kecuali `cond.kosong`. */
export function cocokKondisi(cond: FieldCondition, nilai: string): boolean {
  const value = nilai.trim()
  if (value === '') return cond.kosong === true
  if (cond.in && !cond.in.includes(value)) return false
  if (cond.notIn && cond.notIn.includes(value)) return false
  if (cond.min !== undefined || cond.max !== undefined) {
    const angka = Number(value)
    if (!Number.isFinite(angka)) return false
    if (cond.min !== undefined && angka < cond.min) return false
    if (cond.max !== undefined && angka > cond.max) return false
  }
  return true
}

export const T = (name: string, label: string, extra: Partial<FieldDef> = {}): FieldDef => ({ name, label, type: 'text', ...extra })
export const D = (name: string, label: string, extra: Partial<FieldDef> = {}): FieldDef => ({ name, label, type: 'date', ...extra })
export const N = (name: string, label: string, extra: Partial<FieldDef> = {}): FieldDef => ({ name, label, type: 'number', ...extra })
export const A = (name: string, label: string, extra: Partial<FieldDef> = {}): FieldDef => ({ name, label, type: 'textarea', wide: true, ...extra })
export const R = (name: string, label: string, entity: string, extra: Partial<FieldDef> = {}): FieldDef => ({ name, label, type: 'ref', entity, ...extra })
export const S = (name: string, label: string, options: FieldOption[], extra: Partial<FieldDef> = {}): FieldDef => ({ name, label, type: 'select', options, ...extra })
/**
 * Pilihan jamak opsi master (MAKE-018): nilai form = daftar ID, dikirim `kolom[]`; wajib = minimal satu. Nilainya di luar
 * nilai teks form: dikirim lewat argumen ketiga event `submit` (digabung otomatis HANYA oleh RiwayatListSection) dan
 * TIDAK bisa menjadi pemicu `showWhen`/`requiredWhen`/`compute`/`when`.
 */
export const M = (name: string, label: string, entity: string, extra: Partial<FieldDef> = {}): FieldDef => ({ name, label, type: 'multiselect', entity, ...extra })

export const defineRiwayatJenis = (config: RiwayatJenisConfig): RiwayatJenisConfig => config
