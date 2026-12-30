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

/** Level baris matriks pejabat penetap (DBV-501 `dis_matriks_kewenangan.level`). */
export type LevelPenetap = 'ppk' | 'jptm' | 'jptp' | 'adm' | 'pgw' | 'dir'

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
  /** Hanya dari `GET disiplin/pegawai/{nip}` (CR-412): false bila pegawai berstatus tidak aktif di SIMPEG. */
  aktif?: boolean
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
  penandatangan_sebagai: 'plt' | 'plh' | 'definitif' | null
  id_jenis_hukuman: number | null
  pelanggaran: string | null
  dampak_keuangan: string | null
  /** CR-410 (butir E): isian per kasus "Berdampak keuangan?" (terisi dari jenis, dapat diubah PIC); null = belum dijawab. */
  berdampak_keuangan?: 'ya' | 'tidak' | null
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

// ------------------------------------------------------------------ Tahap 6–9 + koreksi (MAKE-508, CR-266, MAKE-516)

export type JenisBlokir = 'kgb_pangkat' | 'promosi'

export interface Blokir {
  jenis: JenisBlokir
  mulai: string
  akhir: string | null
  dibuka_pada: string | null
  alasan_buka: string | null
}

/** `isian.penyampaian` (Tahap 6, fase `ba` → `masa` → `selesai`). */
export interface Penyampaian {
  fase: 'ba' | 'masa' | 'selesai'
  tgl_penyampaian: string | null
  hadir: boolean | null
  tgl_diterima: string | null
  jenis_upaya: 'keberatan' | 'banding' | null
  pemutus_upaya: string | null
  batas_upaya: string | null
  masa_upaya_lewat: boolean | null
  tanpa_upaya: boolean
  rencana_efektif: string | null
  /** CR-411 (K-58 butir F): tanggal efektif hasil hitungan (fase `masa`/`selesai`); isian awal "Tetapkan tanggal efektif". */
  efektif_hitungan?: string | null
  tgl_efektif: string | null
  /** CR-411 (DBV-513): alasan bila tanggal efektif yang ditetapkan berbeda dari hitungan. */
  alasan_tgl_efektif?: string | null
  tgl_akhir: string | null
  blokir: Blokir[]
  diubah_pada: string | null
}

export type Putusan = 'memperkuat' | 'memperingan' | 'memperberat' | 'mengubah' | 'mencabut' | 'membatalkan' | 'tidak_diterima'

/** `isian.upaya` (Tahap 6 fase `masa`; dicatat PIC atau terlapor). */
export interface Upaya {
  jenis: 'keberatan' | 'banding'
  tgl_pengajuan: string
  alasan: string | null
  dicatat_peran: 'pic' | 'terlapor'
  pemutus: string | null
  putusan: Putusan | null
  nomor_putusan: string | null
  tgl_putusan: string | null
  tgl_berlaku: string | null
  /** CR-266 b: jenis semula bila hukuman pengganti dipasang (DBV-506). */
  hukuman_semula: { id: number; nama: string | null; tingkat: string | null; dampak_keuangan: string | null } | null
  diubah_pada: string | null
}

export interface DampakLayanan {
  layanan: 'riwayat_disiplin' | 'kgb' | 'kenaikan_pangkat' | 'promosi_mutasi'
  label: string
  terdampak: boolean
  sampai: string | null
}

/** `isian.eksekusi` (Tahap 7–8). */
export interface Eksekusi {
  id_riwayat_hukdis: number | null
  riwayat_ditulis_pada: string | null
  sdm_selesai_pada: string | null
  dampak: DampakLayanan[]
  periode_seharusnya: string | null
  periode_realisasi: string | null
  nilai_potongan: string | null
  alasan_terlambat: string | null
  keuangan_selesai_pada: string | null
  diubah_pada: string | null
}

export type CekPenutupan = 'cek_riwayat' | 'cek_keuangan' | 'cek_dokumen' | 'cek_blokir' | 'cek_pemulihan_nama_baik'

/** `isian.penutupan` (Tahap 9): centang + jalur + tabel pencocokan otomatis. */
export interface Penutupan extends Record<CekPenutupan, boolean> {
  jalur_pemulihan: boolean
  cek_wajib: CekPenutupan[]
  /** MAKE-516 (keputusan 14): label butir yang berbeda dari bawaan FE, mis. pengembalian potongan. */
  cek_label: Partial<Record<CekPenutupan, string>>
  catatan: string | null
  ditutup_pada: string | null
  pencocokan: {
    jenis_hukuman: string | null
    nomor_keputusan: string | null
    riwayat: { id: number; jenis_hukdis: string | null; tmtsk: string | null; akhir_hukdis: string | null; no_sk: string | null; status: number } | null
    berdampak_keuangan: boolean
    realisasi_keuangan: {
      periode: string | null
      nilai_potongan: string | null
      /** CR-411 (K-58 butir H): periode seharusnya, selisih (terlambat/sebelum bulan efektif) dan alasannya. */
      seharusnya?: string | null
      sebelum_efektif?: boolean
      selisih?: boolean
      alasan_selisih?: string | null
    } | null
    blokir: Blokir[]
    jumlah_dokumen: number
  }
}

export type HasilKoreksi = 'ubah' | 'tanggal' | 'batal'

/** `isian.koreksi` (mode koreksi/pemulihan FD-21, MAKE-516). */
export interface Koreksi {
  id: number
  dasar: string | null
  nomor_dasar: string | null
  tgl_dasar: string | null
  hasil: HasilKoreksi | null
  id_jenis_hukuman_pengganti: number | null
  hukuman_semula: { id: number; nama: string | null } | null
  tgl_efektif_semula: string | null
  tgl_mulai_benar: string | null
  cek_riwayat: boolean
  cek_blokir: boolean
  cek_keuangan: boolean
  mulai_pada: string | null
  batas: string | null
  /** Keputusan 12: "Batalkan koreksi" hanya selama DK.1 koreksi aktif belum diunggah (DBV-508). */
  bisa_dibatalkan: boolean
}

export interface KoreksiRiwayat {
  id: number
  dasar: string | null
  hasil: HasilKoreksi | null
  selesai_pada: string | null
  dibatalkan_pada: string | null
}

/** CR-270: ringkasan keputusan untuk Biro Keuangan (`GET kasus/{id}` peran K; [P `vDetail`] keuangan). */
export interface KeputusanKeuangan {
  nomor: string | null
  tanggal: string | null
  hukuman: { nama: string | null; persen_tunkin: number | null; masa_bulan: number | null } | null
  dampak_keuangan: string | null
  tgl_efektif: string | null
  tgl_akhir: string | null
  periode_potongan: { seharusnya: string | null; realisasi: string | null }
}

/** `GET kasus/{id}` — PIC lengkap; Biro Keuangan hanya `kasus` (DTO terbatas) + `keputusan` (CR-270) + `dokumen`. */
export interface DetailKasus {
  kasus: Kasus
  /** Hanya untuk Biro Keuangan (CR-270). */
  keputusan?: KeputusanKeuangan
  isian?: {
    verifikasi: Verifikasi | null
    pemeriksaan?: Pemeriksaan | null
    analisis?: Analisis | null
    keputusan?: Keputusan | null
    penyampaian?: Penyampaian | null
    upaya?: Upaya | null
    eksekusi?: Eksekusi | null
    penutupan?: Penutupan | null
    koreksi?: Koreksi | null
    koreksi_riwayat?: KoreksiRiwayat[]
  }
  /** `peringatan` (CR-409): aturan peraturan yang tidak dipenuhi menurut isian — tidak menahan selesaikan. */
  kelengkapan?: { kurang: Kurang; galat: Record<string, string>; peringatan?: Peringatan[] } | null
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

/** `GET pegawai?q=` (K-35): hasil pencarian terlapor/pelapor pegawai — empat kolom + penanda `aktif` (CR-412). */
export interface PegawaiRingkas {
  nip: string
  nama: string
  jabatan: string | null
  unit: string | null
  /** CR-412 (K-58 butir K): false = `pegawai.status` tidak aktif (hanya pencarian terlapor). */
  aktif?: boolean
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

// ------------------------------------------------------------------ Menu pegawai (MAKE-516 `saya/*`) dan Koreksi Data

export type StatusKeputusanSaya =
  | 'dibatalkan_koreksi'
  | 'dicabut'
  | 'dibatalkan'
  | 'tidak_terbukti'
  | 'koreksi'
  | 'berakhir'
  | 'efektif'
  | 'menunggu_putusan'
  | 'upaya_diputus'
  | 'masa_upaya'
  | 'menunggu_efektif'

export interface LangkahKemajuan {
  langkah: 'disampaikan' | 'diterima' | 'upaya' | 'efektif'
  label: string
  keterangan: string | null
  selesai: boolean
}

/** Item `GET saya/keputusan` (DTO pegawai; tanpa pelapor/uraian/penandatangan/diktum, AC-D07.12). */
export interface KeputusanSaya {
  id: number
  nomor: string
  judul: string
  hasil: 'terbukti' | 'tidak_terbukti' | null
  status: StatusKeputusanSaya
  hukuman: { nama: string | null; tingkat: string | null; masa_bulan: number | null } | null
  /**
   * Keputusan 5 Sahisnu: `pejabat_penetap` = jabatan (snapshot matriks), tanpa nama orang. CR-270: `level_penetap` = level baris
   * matriks (`ppk` → kalimat keberatan tanpa tembusan, [P `pejLvl()`]).
   */
  keputusan: { nomor: string | null; tanggal: string | null; pejabat_penetap: string | null; level_penetap: LevelPenetap | null }
  penyampaian: { tgl_penyampaian: string | null; hadir: boolean | null; tgl_diterima: string | null }
  upaya: {
    jenis: 'keberatan' | 'banding' | null
    /** CR-270: lama masa upaya (P07, hari kerja) — dari server, bukan konstanta. */
    lama_hari_kerja: number | null
    pemutus: string | null
    batas: string | null
    sisa_hari_kerja: number | null
    masa_lewat: boolean
    bisa_dicatat: boolean
    alasan_tidak_bisa: string | null
    pengajuan: {
      jenis: 'keberatan' | 'banding'
      tgl_pengajuan: string
      dicatat_peran: 'pic' | 'terlapor'
      putusan: Putusan | null
      putusan_label: string | null
      nomor_putusan: string | null
      tgl_putusan: string | null
      tgl_berlaku: string | null
    } | null
  } | null
  rencana_efektif: string | null
  tgl_efektif: string | null
  tgl_akhir: string | null
  kemajuan: LangkahKemajuan[]
  dampak: {
    berdampak_keuangan: boolean
    dampak_keuangan: string | null
    periode_mulai: string | null
    periode_akhir: string | null
    blokir: { jenis: JenisBlokir; label: string; mulai: string; akhir: string | null; dibuka_pada: string | null }[]
  } | null
  dokumen: { id: number; kode: string; nama: string }[]
  bisa_koreksi_data: boolean
  dilihat_pada: string | null
}

/** `GET saya/beranda` (AC-D08.5–AC-D08.7): angka milik sendiri int, statistik anonim string ("<5"). */
export interface BerandaSaya {
  keputusan: number
  koreksi_data_diproses: number
  statistik: { tahun: number; teregistrasi: string; selesai: string; keputusan_ditetapkan: string }
  wbs_url: string | null
}

export type DataKoreksi = 'potongan_tunkin' | 'riwayat_disiplin' | 'pemblokiran' | 'tanggal_masa'
export type StatusKoreksiData = 'diajukan' | 'selesai' | 'ditolak'

/** Item permohonan koreksi data (pegawai: `saya/koreksi-data`; PIC: `koreksi-data` + pemohon dan tenggat P03). */
export interface KoreksiData {
  id: number
  nomor: string
  kasus: { id: number; nomor: string } | null
  data: DataKoreksi
  data_label: string
  tercatat: string
  seharusnya: string
  penjelasan: string | null
  bukti: { nama: string | null; ukuran: number | null; mime: string | null } | null
  status: StatusKoreksiData
  tanggapan: string | null
  diajukan_pada: string
  selesai_pada: string | null
  pemohon?: { nip: string; nama: string | null }
  batas?: string | null
  sisa_hari_kerja?: number | null
  lewat_hari?: number
  selesai_oleh?: string | null
}

export interface HalamanKoreksiSaya extends Halaman<KoreksiData> {
  kasus_tersedia: { id: number; nomor: string; hukuman: string | null }[]
}

export interface IsianKoreksiData {
  id_kasus: number | null
  data: DataKoreksi | ''
  tercatat: string
  seharusnya: string
  penjelasan: string
  bukti: File | null
}

export interface IsianUpayaSaya {
  tgl_pengajuan: string
  salinan_surat: File | null
  tanda_terima: File | null
  alasan: string
  pernyataan: boolean
}

// ------------------------------------------------------------------ irisan 4 (MAKE-510 kontrak beku; FE MAKE-511, PRD §7.10)

/** Objek `periode` respons (K-51, K-52): `dari`/`sampai` tanggal WIB inklusif, `null` untuk `semua`. */
export interface PeriodeLaporan {
  kode: string
  label: string
  dari: string | null
  sampai: string | null
}

/** `GET dashboard` P — operasional, angka asli. */
export interface DashboardOperasional {
  jenis: 'operasional'
  periode: PeriodeLaporan
  unit: { id: number; nama: string } | null
  pilihan_unit: { id: number; nama: string }[]
  cakupan: number
  kpi: { teregistrasi: number; berjalan: number; selesai: number; tidak_dilanjutkan: number; lewat_tenggat: number }
  per_tahap: { tahap: number; label: string; jumlah: number }[]
  jenis_keputusan: { ringan: number; sedang: number; berat: number; sanksi_moral: number; tidak_terbukti: number; total: number }
  ketepatan_waktu: { tahap_selesai: number; tepat_waktu: number; persen: number | null; median_hari_kerja: number | null; median_dari?: number }
  pola: { kode: number; label: string; jumlah: number }[]
  pola_lainnya_uraian: string[]
  tren: { bulan: string; masuk: number; diputus: number }[]
  upaya_administratif: { diajukan: number; menguatkan: number; mengubah: number; membatalkan: number; tidak_dapat_diterima: number; belum_diputus: number }
  kepatuhan_eksekusi: { sdm_selesai: number; sdm_total: number; blokir_aktif: number; potongan_tepat: number; potongan_total: number; koreksi_pemulihan: number }
}

/** `GET dashboard` G/K — anonim (AC-D09.1): semua angka teks, 0–4 → "<5". */
export interface DashboardAnonim {
  jenis: 'anonim'
  periode: PeriodeLaporan
  teregistrasi: string
  selesai: string
  keputusan_ditetapkan: string
  keputusan_per_tingkat: { ringan: string; sedang: string; berat: string; tidak_terbukti: string }
}

export type DashboardDisiplin = DashboardOperasional | DashboardAnonim

/** `GET laporan-anonim` (P, SK F.6): pratinjau indikator anonim. */
export interface LaporanAnonim {
  periode: PeriodeLaporan
  indikator: { kode: string; label: string; nilai: string; definisi: string }[]
}

/** `GET laporan-semester` (P; SK F.1, F.3, F.4): indikator internal (angka asli). */
export interface IndikatorSemester {
  acuan: string
  kode: string
  label: string
  nilai: string | null
  data: Record<string, number | null> | null
  rincian: Record<string, string | number>[] | null
  catatan: string | null
}

export interface LaporanSemester {
  semester: 1 | 2
  tahun: number
  dari: string
  sampai: string
  indikator: IndikatorSemester[]
}

export type JenisUsulanValidasi = 'promosi' | 'mutasi' | 'penugasan_berisiko'
export type HasilValidasi = 'dapat_diproses' | 'dapat_diproses_dengan_catatan' | 'tidak_dapat_diproses'
export type StatusButirValidasi = 'diblokir' | 'tidak_ada' | 'peringatan' | 'data_belum_tersedia' | 'kebijakan_internal'

/** `GET validasi?nip=&jenis=` (P; SK E.2). */
export interface Validasi {
  pegawai: { nip: string; nama: string; jabatan: string | null; unit: string | null }
  jenis: JenisUsulanValidasi
  hasil: HasilValidasi
  butir: {
    kode: string
    label: string
    status: StatusButirValidasi | string
    /** `belum_final` (CR-409, susulan CR-408): pemberhentian yang belum final (PP 79/2021 Ps 28). */
    rincian: { nomor_kasus?: string; hukuman?: string | null; akhir?: string | null; belum_final?: boolean }[]
    dasar: string
  }[]
  peringatan: string[]
  pemberitahuan: string | null
  catatan: string | null
}

/** `POST validasi` → 201. */
export interface CatatanValidasi {
  id: number
  jenis: JenisUsulanValidasi
  hasil: 'memenuhi' | 'tidak_memenuhi'
  alasan: string | null
  dicatat_pada: string
  validasi: Validasi
}

export type StatusKeuangan =
  | 'dibatalkan'
  | 'menunggu_tanggal_efektif'
  | 'perlu_tindak_lanjut'
  | 'gaji_dihentikan'
  | 'potongan_berjalan'
  | 'penyesuaian_berjalan'
  | 'selesai'

/** Item `GET keuangan` (K, K-50; FD-06: tanpa pelapor/uraian/pelanggaran/pejabat). */
export interface KasusKeuangan {
  id: number
  nomor: string
  tahap: number
  keadaan: Keadaan
  terlapor: { nama: string; unit: string | null }
  hukuman: { nama: string; persen_tunkin: number | null; masa_bulan: number | null } | null
  dampak_keuangan: string | null
  tgl_efektif: string | null
  periode: { mulai: string | null; akhir: string | null; seterusnya: boolean } | null
  status: StatusKeuangan
  status_label: string
}

export interface HalamanKeuangan extends Halaman<KasusKeuangan> {
  kpi: { perlu_tindak_lanjut: number; potongan_berjalan: number; menunggu_tanggal_efektif: number; tepat_periode: { tepat: number; total: number } }
}

/** Baris `GET audit` (A, FD-33). */
export interface BarisAudit {
  id: number
  waktu: string
  pengguna: { id: number | null; nama: string | null; nip: string | null } | null
  entitas: string
  entitas_id: string | null
  event: string
  sebelum: Record<string, unknown> | null
  sesudah: Record<string, unknown> | null
}

export interface HalamanAudit extends Halaman<BarisAudit> {
  pilihan_jenis: { kode: string; label: string }[]
}

export interface FilterAudit {
  dari?: string
  sampai?: string
  pengguna?: string
  jenis?: string
  kasus?: string
  q?: string
  page?: number
  per_page?: number
}

// ------------------------------------------------------------------ Pengaturan (A; MAKE-503 kontrak, MAKE-511 FE)

export interface Petugas {
  id: number
  id_pengguna: number
  /** "NIP - nama - jabatan" (kompatibilitas); tampilan memakai kolom terpisah di bawah (CR-407). */
  label: string
  nip: string | null
  nama: string | null
  jabatan: string | null
  unit: string | null
  peran: PeranPetugas
  status: number
  akun_memenuhi_syarat: boolean
  bisa_hapus: boolean
  alasan_tidak_bisa_hapus: string | null
  dibuat_pada: string | null
  diubah_pada: string | null
}

/** Kandidat petugas (K-40 = B): pola pencarian Registrasi. */
export interface KandidatPetugas {
  id_pengguna: number
  label: string
  nip: string | null
  nama: string | null
  jabatan: string | null
  unit: string | null
}

export interface ParameterDisiplin {
  kode: string
  nama: string
  nilai: number
  satuan: string
  acuan: string | null
  kebijakan_internal: boolean
  diubah_pada: string | null
}

export interface JenisHukumanAdmin extends JenisHukuman {
  id_jenis_hukdis: number | null
  order: number
  terkunci: boolean
  kolom_terkunci: string[]
}

export type IsianJenisHukuman = Omit<JenisHukumanAdmin, 'id' | 'terkunci' | 'kolom_terkunci'>

export interface MatriksKewenangan {
  id: number
  penetap: string
  level: LevelPenetap
  level_label: string
  pemutus: string
  penetapan: 'contoh' | 'ditetapkan'
  penetapan_label: string
  order: number
  status: number
  bisa_hapus: boolean
  alasan_tidak_bisa_hapus: string | null
}

export type IsianMatriks = Pick<MatriksKewenangan, 'penetap' | 'level' | 'pemutus' | 'penetapan' | 'order' | 'status'>

/** CR-409 (prinsip peringatan): satu peringatan per kolom isian; aplikasi mencatat kenyataan sesuai dokumen. */
export interface Peringatan {
  kolom: string
  pesan: string
}
