/** Data & router uji modul Disiplin (NIP fiktif). Bukan spec. */
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import type {
  DetailKasus,
  Eksekusi,
  Kasus,
  KasusItem,
  KeputusanSaya,
  Koreksi,
  KoreksiData,
  Penutupan,
  Penyampaian,
  ReferensiDisiplin,
  Terlapor,
  Upaya,
  Verifikasi,
} from '../types'

const Kosong = { template: '<div />' }

export function routerUji(): Router {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'beranda', component: Kosong },
      { path: '/403', name: 'forbidden', component: Kosong },
      { path: '/disiplin/tugas', name: 'disiplin-tugas', component: Kosong },
      { path: '/disiplin/kasus', name: 'disiplin-kasus', component: Kosong },
      { path: '/disiplin/kasus/:id', name: 'disiplin-kasus-detail', component: Kosong },
      { path: '/disiplin/registrasi', name: 'disiplin-registrasi', component: Kosong },
      { path: '/disiplin/beranda', name: 'disiplin-beranda', component: Kosong },
      { path: '/disiplin/keputusan', name: 'disiplin-keputusan', component: Kosong },
      { path: '/disiplin/keputusan/:id/upaya', name: 'disiplin-keputusan-upaya', component: Kosong },
      { path: '/disiplin/koreksi-data', name: 'disiplin-koreksi-data', component: Kosong },
      { path: '/disiplin/dashboard', name: 'disiplin-dashboard', component: Kosong },
      { path: '/disiplin/laporan', name: 'disiplin-laporan', component: Kosong },
      { path: '/disiplin/laporan-semester', name: 'disiplin-laporan-semester', component: Kosong },
      { path: '/disiplin/validasi', name: 'disiplin-validasi', component: Kosong },
      { path: '/disiplin/keuangan', name: 'disiplin-keuangan', component: Kosong },
      { path: '/disiplin/pengaturan/:tab?', name: 'disiplin-pengaturan', component: Kosong },
      { path: '/disiplin/audit', name: 'disiplin-audit', component: Kosong },
    ],
  })
}

export const terlapor: Terlapor = {
  nip: '199001012020011001',
  nama: 'Pegawai Contoh, S.T.',
  jabatan: 'Analis',
  unit: 'Bagian Uji',
  satker: 'Biro Uji',
  pangkat_gol: 'Penata Muda (III/a)',
  nama_atasan: 'Atasan Contoh',
  jenis_asn: 'PNS',
  penempatan: 'pusat',
}

export const itemKasus = (id: number, ubah: Partial<KasusItem> = {}): KasusItem => ({
  id,
  nomor: `DT-2026-000${id}`,
  jalur: 'disiplin',
  tahap: 1,
  keadaan: 'berjalan',
  mode: 'normal',
  terlapor,
  batas_tahap: '2026-12-20',
  lewat_hari: 0,
  sisa_hari_kerja: 5,
  nomor_arsip: null,
  ...ubah,
})

export const verifikasiKosong = (ubah: Partial<Verifikasi> = {}): Verifikasi => ({
  hasil: null,
  kewenangan: null,
  pola_perkiraan: null,
  pola_lainnya_uraian: null,
  kode_alasan: null,
  tujuan_pengalihan: null,
  benturan: null,
  benturan_pihak: null,
  benturan_uraian: null,
  benturan_tindak: null,
  diubah_pada: null,
  ...ubah,
})

export function detailKasus(
  ubah: { kasus?: Partial<Kasus>; verifikasi?: Verifikasi | null; kurang?: { isian: string[]; dokumen: string[] } } = {},
): DetailKasus {
  const kasus: Kasus = {
    id: 7,
    nomor: 'DT-2026-0007',
    jalur: 'disiplin',
    tahap: 2,
    keadaan: 'berjalan',
    mode: 'normal',
    batas_tahap: '2026-12-20',
    lewat_hari: 0,
    sisa_hari_kerja: 5,
    terlapor,
    sumber: 1,
    tgl_diterima: '2026-12-01',
    pelapor_jenis: 'pegawai',
    uraian: 'Uraian contoh',
    kasus_induk: null,
    kasus_tergabung: [],
    itikad_buruk: false,
    itikad_buruk_catatan: null,
    nomor_arsip: null,
    ...ubah.kasus,
  }
  return {
    kasus,
    isian: { verifikasi: ubah.verifikasi === undefined ? verifikasiKosong() : ubah.verifikasi },
    kelengkapan: kasus.keadaan === 'berjalan' ? { kurang: ubah.kurang ?? { isian: [], dokumen: [] }, galat: {} } : null,
    dokumen: [],
    pemeriksaan_otomatis: { terlapor_terdaftar: true, jenis_asn: 'PNS', penempatan: 'pusat', kasus_aktif_lain: [] },
  }
}

export const referensi: ReferensiDisiplin = {
  sumber: [{ kode: 1, label: 'Laporan atasan' }],
  pola: [
    { kode: 1, label: 'Pola satu' },
    { kode: 0, label: 'Di luar Tabel 1 (lainnya)' },
  ],
  kewenangan: [
    { kode: 'atasan', label: 'Atasan langsung terlapor' },
    { kode: 'instansi', label: 'Dialihkan ke instansi lain' },
  ],
  kode_alasan: [
    { kode: 'H01', alasan: 'Tidak cukup bukti', kelompok: 'hentikan', status: 1 },
    { kode: 'G01', alasan: 'Digabung dengan kasus lain', kelompok: 'gabung', status: 1 },
    { kode: 'K02', alasan: 'Kesalahan unggah berkas', kelompok: 'versi', status: 1 },
  ],
  jenis_dokumen: [
    { kode: 'D1.2', nama: 'Dokumen sumber', tahap: 1, jalur: 'semua', status: 1 },
    { kode: 'D2.1', nama: 'Berita acara verifikasi', tahap: 2, jalur: 'semua', status: 1 },
    { kode: 'D2.2', nama: 'Surat tugas pemeriksaan', tahap: 2, jalur: 'semua', status: 1 },
    { kode: 'D2.3', nama: 'Surat penghentian/pengalihan/penggabungan', tahap: 2, jalur: 'semua', status: 1 },
  ],
}

// ------------------------------------------------------------------ MAKE-509 (Tahap 6–9, koreksi, menu pegawai)

export const penyampaian = (ubah: Partial<Penyampaian> = {}): Penyampaian => ({
  fase: 'masa',
  tgl_penyampaian: '2026-12-14',
  hadir: true,
  tgl_diterima: '2026-12-14',
  jenis_upaya: 'keberatan',
  pemutus_upaya: 'Sekretaris Kementerian Contoh',
  batas_upaya: '2027-01-05',
  masa_upaya_lewat: false,
  tanpa_upaya: false,
  rencana_efektif: '2027-01-06',
  tgl_efektif: null,
  tgl_akhir: null,
  blokir: [],
  diubah_pada: null,
  ...ubah,
})

export const upaya = (ubah: Partial<Upaya> = {}): Upaya => ({
  jenis: 'keberatan',
  tgl_pengajuan: '2026-12-18',
  alasan: null,
  dicatat_peran: 'terlapor',
  pemutus: 'Sekretaris Kementerian Contoh',
  putusan: null,
  nomor_putusan: null,
  tgl_putusan: null,
  tgl_berlaku: null,
  hukuman_semula: null,
  diubah_pada: null,
  ...ubah,
})

export const eksekusi = (ubah: Partial<Eksekusi> = {}): Eksekusi => ({
  id_riwayat_hukdis: null,
  riwayat_ditulis_pada: null,
  sdm_selesai_pada: null,
  dampak: [
    { layanan: 'riwayat_disiplin', label: 'Riwayat hukuman disiplin', terdampak: true, sampai: '2027-12-21' },
    { layanan: 'kgb', label: 'Kenaikan gaji berkala', terdampak: true, sampai: '2027-12-21' },
    { layanan: 'kenaikan_pangkat', label: 'Kenaikan pangkat', terdampak: true, sampai: '2027-12-21' },
    { layanan: 'promosi_mutasi', label: 'Promosi/mutasi', terdampak: false, sampai: null },
  ],
  periode_seharusnya: '2027-01',
  periode_realisasi: null,
  nilai_potongan: null,
  alasan_terlambat: null,
  keuangan_selesai_pada: null,
  diubah_pada: null,
  ...ubah,
})

export const penutupan = (ubah: Partial<Penutupan> = {}): Penutupan => ({
  cek_riwayat: false,
  cek_keuangan: false,
  cek_dokumen: false,
  cek_blokir: false,
  cek_pemulihan_nama_baik: false,
  jalur_pemulihan: false,
  cek_wajib: ['cek_riwayat', 'cek_keuangan', 'cek_dokumen', 'cek_blokir'],
  cek_label: {},
  catatan: null,
  ditutup_pada: null,
  pencocokan: {
    jenis_hukuman: 'Penundaan kenaikan gaji berkala selama 1 tahun',
    nomor_keputusan: 'KEP-07/BUC/XII/2026',
    riwayat: { id: 31, jenis_hukdis: 'Penundaan KGB 1 tahun', tmtsk: '2026-12-21', akhir_hukdis: '2027-12-21', no_sk: 'KEP-07/BUC/XII/2026', status: 1 },
    berdampak_keuangan: false,
    realisasi_keuangan: null,
    blokir: [{ jenis: 'kgb_pangkat', mulai: '2026-12-21', akhir: '2027-12-21', dibuka_pada: null, alasan_buka: null }],
    jumlah_dokumen: 14,
  },
  ...ubah,
})

export const koreksi = (ubah: Partial<Koreksi> = {}): Koreksi => ({
  id: 3,
  dasar: 'Putusan keberatan mengubah keputusan',
  nomor_dasar: null,
  tgl_dasar: null,
  hasil: 'ubah',
  id_jenis_hukuman_pengganti: null,
  hukuman_semula: { id: 4, nama: 'Penundaan kenaikan gaji berkala selama 1 tahun' },
  tgl_efektif_semula: '2026-12-21',
  tgl_mulai_benar: null,
  cek_riwayat: false,
  cek_blokir: false,
  cek_keuangan: false,
  mulai_pada: '2026-12-22T02:00:00Z',
  batas: '2027-01-05',
  bisa_dibatalkan: true,
  ...ubah,
})

export const keputusanSaya = (ubah: Partial<KeputusanSaya> = {}): KeputusanSaya => ({
  id: 7,
  nomor: 'DT-2026-0007',
  judul: 'Hukuman disiplin ringan',
  hasil: 'terbukti',
  status: 'masa_upaya',
  hukuman: { nama: 'Teguran tertulis', tingkat: 'ringan', masa_bulan: 0 },
  keputusan: { nomor: 'KEP-07/BUC/XII/2026', tanggal: '2026-12-11', pejabat_penetap: 'Kepala Biro Contoh', level_penetap: 'jptp' },
  penyampaian: { tgl_penyampaian: '2026-12-14', hadir: true, tgl_diterima: '2026-12-14' },
  upaya: {
    jenis: 'keberatan',
    lama_hari_kerja: 14,
    pemutus: 'Sekretaris Kementerian Contoh',
    batas: '2027-01-05',
    sisa_hari_kerja: 9,
    masa_lewat: false,
    bisa_dicatat: true,
    alasan_tidak_bisa: null,
    pengajuan: null,
  },
  rencana_efektif: '2027-01-06',
  tgl_efektif: null,
  tgl_akhir: null,
  kemajuan: [
    { langkah: 'disampaikan', label: 'Disampaikan', keterangan: '2026-12-14', selesai: true },
    { langkah: 'diterima', label: 'Diterima', keterangan: '2026-12-14', selesai: true },
    { langkah: 'upaya', label: 'Masa keberatan', keterangan: 's.d. 2027-01-05', selesai: false },
    { langkah: 'efektif', label: 'Efektif', keterangan: null, selesai: false },
  ],
  dampak: null,
  dokumen: [
    { id: 31, kode: 'D5.1', nama: 'Keputusan pejabat yang berwenang' },
    { id: 40, kode: 'D6.1', nama: 'Berita acara penyampaian' },
  ],
  bisa_koreksi_data: false,
  dilihat_pada: null,
  ...ubah,
})

export const koreksiData = (id: number, ubah: Partial<KoreksiData> = {}): KoreksiData => ({
  id,
  nomor: `KD-2026-000${id}`,
  kasus: { id: 7, nomor: 'DT-2026-0007' },
  data: 'potongan_tunkin',
  data_label: 'Potongan tunjangan kinerja',
  tercatat: 'Potongan 25% Januari 2027',
  seharusnya: 'Potongan mulai Februari 2027',
  penjelasan: 'Keputusan efektif sesudah tanggal tutup.',
  bukti: { nama: 'slip.pdf', ukuran: 120000, mime: 'application/pdf' },
  status: 'diajukan',
  tanggapan: null,
  diajukan_pada: '2027-01-10T03:00:00Z',
  selesai_pada: null,
  ...ubah,
})

/**
 * MAKE-513 (sinkron main CR-310): tiap view Disiplin membungkus isinya dengan `<RedesignShell>`. Spec view memasang halaman
 * tanpa kerangka induk, jadi kerangka di-stub (pola `HomeView.spec.ts`): yang diuji isi halaman, bukan sidebar/navbar.
 */
export const STUB_KERANGKA = { RedesignShell: { template: '<div><slot /></div>' } }
