/**
 * Tipe kontrak API modul Disiplin Terintegrasi (`api/v1/disiplin`, README `backend/app/Controllers/Api/Disiplin/README.md`,
 * MAKE-503/MAKE-504 + keputusan K-29..K-34). Interceptor `@/lib/axios` sudah membuka amplop `{status, data}`.
 */
export type PeranPetugas = 'pic' | 'keuangan'
export type Keadaan = 'berjalan' | 'selesai' | 'tidak_dilanjutkan'
export type PelaporJenis = 'pegawai' | 'manual' | 'anonim'
export type HasilVerifikasi = 'lanjut' | 'hentikan' | 'alihkan' | 'gabung'
export type Saring = 'aktif' | 'lewat' | 'selesai' | 'tidak' | 'semua'

/** `GET saya` (role 1–7). */
export interface SayaDisiplin {
  peran: PeranPetugas[]
  menu_petugas: boolean
  menu_pegawai: boolean
  menu_pengaturan: boolean
  jumlah_tugas: number
}

export interface OpsiKode<K = string | number> {
  kode: K
  label: string
}

export interface KodeAlasan {
  kode: string
  alasan: string
  kelompok: string
  status: number
}

export interface JenisDokumen {
  kode: string
  nama: string
  tahap: number | null
  jalur: string
  status: number
}

export type TingkatHukuman = 'ringan' | 'sedang' | 'berat' | 'sanksi_moral'

/** Jenis hukuman aktif (`GET referensi` → `jenis_hukuman[untuk]`, DTO `JenisHukuman`). */
export interface JenisHukuman {
  id: number
  untuk: 'PNS' | 'PPPK' | 'KE'
  tingkat: TingkatHukuman
  kelompok: '' | 'berlaku' | 'ditunda' | null
  nama: string
  dasar: string
  masa_bulan: number
  persen_tunkin: number | null
  upaya: 'keberatan' | 'banding' | 'tidak_ada' | 'belum_ditetapkan'
  blokir_kgb_pangkat: boolean
  blokir_promosi: boolean
  berdampak_keuangan: boolean
  keterangan_keuangan: string | null
  pemberhentian: boolean
  status: number
}

/** Pejabat penetap pilihan Tahap 4: baris matriks aktif yang `ditetapkan` (AC-D05.5). */
export interface PenetapMatriks {
  id: number
  penetap: string
  level: string
  pemutus: string
}

/** `GET referensi` (P, K) — bagian yang dipakai Tahap 1–5. */
export interface ReferensiDisiplin {
  sumber: OpsiKode<number>[]
  pola: OpsiKode<number>[]
  keterkaitan?: OpsiKode<string>[]
  kewenangan: OpsiKode<string>[]
  kode_alasan: KodeAlasan[]
  jenis_dokumen: JenisDokumen[]
  jenis_hukuman?: Partial<Record<'PNS' | 'PPPK' | 'KE', JenisHukuman[]>>
  penetap?: PenetapMatriks[]
}

export interface Terlapor {
  nip: string
  nama: string
  jabatan: string | null
  unit: string | null
  satker: string | null
  pangkat_gol: string | null
  nama_atasan: string | null
  jenis_asn: 'PNS' | 'PPPK'
  penempatan: string
  /** Hanya dari `GET disiplin/pegawai/{nip}` (CR-263): CPNS dari master `pangkat.cpns`; snapshot kasus tidak memuatnya. */
  status_kepegawaian?: 'PNS' | 'CPNS' | 'PPPK'
}

/** Item daftar kasus (PIC); item Biro Keuangan memuat sebagian kolom saja. */
export interface KasusItem {
  id: number
  nomor: string
  jalur?: string
  tahap: number
  keadaan: Keadaan
  mode: string
  terlapor: Terlapor
  sumber?: number
  tgl_diterima?: string
  tahap_mulai?: string
  batas_tahap?: string | null
  lewat_hari?: number
  /** CR-262: sisa hari kerja sampai batas (null bila lewat/tidak berjalan). */
  sisa_hari_kerja?: number | null
  /** CR-266: upaya administratif diajukan dan putusan belum dicatat; tenggat tampil "Menunggu putusan", tidak lewat tenggat. */
  menunggu_putusan?: boolean
  nomor_arsip: string | null
  dibuat_pada?: string
  dibatalkan?: boolean
}

export interface Halaman<T> {
  items: T[]
  total: number
  page: number
  per_page: number
}

export interface Tugas extends Halaman<KasusItem> {
  /** `mendekati_tenggat`: CR-268, sisa 0..2 HK (tanpa kasus menunggu putusan). */
  kpi: { perlu_ditindak: number; lewat_tenggat: number; mendekati_tenggat: number; koreksi_data: number }
}

export interface Dokumen {
  id: number
  id_kasus: number
  kode: string
  versi: number
  nomor: string | null
  tanggal: string | null
  penandatangan: string | null
  kode_alasan: string | null
  nama_berkas: string
  ukuran: number
  mime: string
  diunggah_peran: string
  dibuat_pada: string
}

export interface DokumenKasus {
  kode: string
  nama: string
  aktif: Dokumen | null
  versi: Dokumen[]
}

export interface Verifikasi {
  hasil: HasilVerifikasi | null
  kewenangan: string | null
  pola_perkiraan: number | null
  /** Uraian perbuatan bila pola = 0 "Di luar Tabel 1 (lainnya)" (K-46, DBV-505). */
  pola_lainnya_uraian: string | null
  kode_alasan: string | null
  tujuan_pengalihan: string | null
  benturan: 'tidak' | 'ada' | null
  benturan_pihak: string | null
  benturan_uraian: string | null
  benturan_tindak: string | null
  diubah_pada: string | null
}

export type Peraturan = 'PP 94/2021' | 'Permenparekraf 10/2024'

/** Butir ketentuan yang dilanggar (Tahap 3; `angka` DBV-504). */
export interface Ketentuan {
  peraturan: Peraturan
  pasal: string
  ayat: string | null
  huruf: string | null
  angka: string | null
  label?: string
}

export interface SaranKetentuan extends Ketentuan {
  label: string
  dipilih: boolean
}

/** `isian.pemeriksaan` (Tahap 3, MAKE-506). */
export interface Pemeriksaan {
  pelaksanaan: 'bap' | 'tanpa' | null
  indikasi_pidana: 'ada' | 'tidak' | null
  pola_utama: number | null
  /** Uraian perbuatan bila pola utama = 0 "Di luar Tabel 1 (lainnya)" (K-46, DBV-505). */
  pola_lainnya_uraian: string | null
  pola_pendukung: number[]
  keterkaitan: string | null
  rekomendasi: 'terbukti' | 'tidak_terbukti' | null
  dampak: 'unit' | 'instansi' | 'negara' | null
  hal_memberatkan: string | null
  hal_meringankan: string | null
  ketentuan: Ketentuan[]
  diktum_ketentuan: string | null
  saran_ketentuan: SaranKetentuan[]
  catatan_tabel: string | null
  diubah_pada: string | null
}

export type UsulanTingkat = 'ringan' | 'sedang' | 'berat' | 'tidak_terbukti'

/** `isian.analisis` (Tahap 4). */
export interface Analisis {
  usulan_tingkat: UsulanTingkat | null
  pejabat: { id: number; penetap: string; pemutus: string; sah: boolean } | null
  catatan_kepegawaian: string | null
  catatan_hukum: string | null
  diubah_pada: string | null
}

/** Snapshot jenis hukuman sesudah Tahap 5 selesai (FD-17). */
export interface SnapshotHukuman {
  nama: string
  dasar: string
  untuk: string
  tingkat: string
  upaya: string
  masa_bulan: number
  persen_tunkin: number | null
  blokir_kgb_pangkat: boolean
  blokir_promosi: boolean
  berdampak_keuangan: boolean
  pemberhentian: boolean
}

/** `isian.keputusan` (Tahap 5; penandatangan sebenarnya DBV-504, K-43 6a; aturan Plt/Plh K-44). */
export interface Keputusan {
  nomor: string | null
  tanggal: string | null
  hasil: 'terbukti' | 'tidak_terbukti' | null
  pejabat_penetap: string | null
  pemutus_keberatan: string | null
  penandatangan: string | null
  penandatangan_sebagai: 'plt' | 'plh' | null
  id_jenis_hukuman: number | null
  pelanggaran: string | null
  dampak_keuangan: string | null
  hukuman: SnapshotHukuman | null
  diputus_pada: string | null
  diubah_pada: string | null
}

export interface Kurang {
  isian: string[]
  dokumen: string[]
}

export interface Kasus {
  id: number
  nomor: string
  tahun?: number
  jalur?: string
  tahap: number
  keadaan: Keadaan
  mode: string
  tahap_mulai?: string
  batas_tahap?: string | null
  lewat_hari?: number
  /** CR-262: sisa hari kerja sampai batas (null bila lewat/tidak berjalan). */
  sisa_hari_kerja?: number | null
  /** CR-266: upaya administratif diajukan dan putusan belum dicatat; tenggat tampil "Menunggu putusan", tidak lewat tenggat. */
  menunggu_putusan?: boolean
  terlapor: Terlapor
  sumber?: number
  nomor_sumber?: string | null
  tgl_diterima?: string
  asal_bukti?: string | null
  pelapor_jenis?: PelaporJenis
  uraian?: string
  kasus_induk?: { id: number; nomor: string } | null
  kasus_tergabung?: { id: number; nomor: string }[]
  itikad_buruk?: boolean
  itikad_buruk_catatan?: string | null
  nomor_arsip: string | null
  dibatalkan?: boolean
  dibuat_pada?: string
  diubah_pada?: string
}

/** `GET kasus/{id}` — PIC lengkap; Biro Keuangan hanya `kasus` (DTO terbatas) + `dokumen`. */
export interface DetailKasus {
  kasus: Kasus
  isian?: {
    verifikasi: Verifikasi | null
    pemeriksaan?: Pemeriksaan | null
    analisis?: Analisis | null
    keputusan?: Keputusan | null
  }
  kelengkapan?: { kurang: Kurang; galat: Record<string, string> } | null
  dokumen: DokumenKasus[]
  pemeriksaan_otomatis?: {
    terlapor_terdaftar: boolean
    jenis_asn: string
    penempatan: string
    kasus_aktif_lain: { id: number; nomor: string; tahap: number }[]
  }
}

export interface Pelapor {
  jenis: PelaporJenis
  nip: string | null
  nama: string | null
  kontak: string | null
}

export interface RiwayatTahap {
  id: number
  jenis: 'tahap' | 'buka_kembali' | 'tidak_lanjut' | 'koreksi'
  tahap: number | null
  mulai: string
  selesai: string | null
  hari_kerja: number | null
  batas_hari: number | null
  lewat: boolean
  oleh: string | null
  catatan: string | null
  dibuat_pada: string
}

export interface RiwayatKasus {
  tahap: RiwayatTahap[]
  dokumen: (Dokumen & { oleh?: string | null })[]
}

/** `GET pegawai?q=` (K-35): hasil pencarian terlapor/pelapor pegawai — hanya empat kolom. */
export interface PegawaiRingkas {
  nip: string
  nama: string
  jabatan: string | null
  unit: string | null
}

/** Body `POST kasus` (registrasi Tahap 1). */
export interface IsianRegistrasi {
  sumber: number | null
  nomor_sumber: string
  tgl_diterima: string
  pelapor_jenis: PelaporJenis
  nip_pelapor: string
  pelapor_nama: string
  pelapor_kontak: string
  asal_bukti: string
  nip_terlapor: string
  uraian: string
}

export interface UnggahDokumen {
  kode: string
  nomor: string
  tanggal: string
  penandatangan: string
  alasan_versi: string
  berkas: File
}

/** Baris daftar dokumen tahap berjalan (jenis dokumen + versi aktif). */
export interface BarisDokumen {
  kode: string
  nama: string
  aktif: Dokumen | null
  /** Kode alasan versi yang diizinkan (mis. D2.2 di Tahap 3 hanya K04, AC-D05.10); kosong = semua kelompok versi. */
  alasanVersi?: string[]
  /** Catatan singkat di bawah nama (mis. "Ganti dengan surat tugas perubahan"). */
  catatan?: string
  /** Galat konsistensi dokumen dari server (mis. D5.1 di luar batas lampiran riwayat, CR-266). */
  galat?: string
}
