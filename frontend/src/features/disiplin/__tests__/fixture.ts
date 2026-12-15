/** Data & router uji modul Disiplin (NIP fiktif). Bukan spec. */
import { createMemoryHistory, createRouter, type Router } from 'vue-router'

import type { DetailKasus, Kasus, KasusItem, ReferensiDisiplin, Terlapor, Verifikasi } from '../types'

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
