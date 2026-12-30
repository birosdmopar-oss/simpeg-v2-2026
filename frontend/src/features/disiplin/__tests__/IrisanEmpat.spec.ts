/**
 * MAKE-511 — FE irisan 4 (PRD §7.10; kontrak MAKE-510): Dashboard (PIC operasional vs G/K anonim, AC-D10.3/AC-D10.5/AC-D10.7),
 * Unduh Laporan anonim + Laporan Semester (pratinjau + unduh), Validasi Promosi/Mutasi (tidak dapat diproses + pemberitahuan,
 * penugasan berisiko dengan catatan, catat lewat ConfirmDialog, catat penugasan berisiko sejak DBV-510), Kasus Berdampak
 * Keuangan (KPI + daftar + tombol ikon Buka), Jejak Audit (filter panel + chip). Data fiktif.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/disiplin.service', async (asli) => {
  const mod = await asli<typeof import('../services/disiplin.service')>()
  return {
    ...mod,
    disiplinService: {
      saya: vi.fn(),
      dashboard: vi.fn(),
      laporanAnonim: vi.fn(),
      unduhLaporanAnonim: vi.fn(),
      laporanSemester: vi.fn(),
      unduhLaporanSemester: vi.fn(),
      validasi: vi.fn(),
      catatValidasi: vi.fn(),
      keuangan: vi.fn(),
      audit: vi.fn(),
      cariPegawai: vi.fn(),
      kartuTerlapor: vi.fn(),
    },
  }
})
vi.mock('@/features/kepegawaian/services/berkasUnduhan', async (asli) => ({
  ...(await asli<typeof import('@/features/kepegawaian/services/berkasUnduhan')>()),
  simpanBerkas: vi.fn(),
}))

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { UiSelect } from '@/shared/ui'

import PilihPegawaiDisiplin from '../components/PilihPegawaiDisiplin.vue'
import { opsiPeriode, ringkasPerubahan, teksPeriodeKeuangan } from '../laporan'
import { disiplinService } from '../services/disiplin.service'
import { resetDisiplin } from '../stores/disiplin'
import type { DashboardAnonim, DashboardOperasional, HalamanKeuangan, Validasi } from '../types'
import AuditView from '../views/AuditView.vue'
import DashboardView from '../views/DashboardView.vue'
import KeuanganView from '../views/KeuanganView.vue'
import LaporanAnonimView from '../views/LaporanAnonimView.vue'
import LaporanSemesterView from '../views/LaporanSemesterView.vue'
import ValidasiView from '../views/ValidasiView.vue'

import { routerUji, STUB_KERANGKA } from './fixture'

const svc = vi.mocked(disiplinService)
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)
const qs = (sel: string) => [...document.body.querySelectorAll<HTMLElement>(sel)]
const teks = (sel: string) => q(sel)?.textContent?.replace(/\s+/g, ' ').trim() ?? ''
/** Teks sel/anak langsung dipisah " | " (textContent menggabungkan sel tanpa spasi). */
const sel = (s: string) => [...(q(s)?.querySelectorAll(':scope > *') ?? [])].map((e) => e.textContent?.replace(/\s+/g, ' ').trim()).join(' | ')
const tombol = (t: string) => qs('button').find((b) => b.textContent?.replace(/\s+/g, ' ').trim() === t)

async function pasang(komponen: object, path = '/disiplin/dashboard') {
  const router = routerUji()
  await router.push(path)
  const w = mount(komponen, { global: { plugins: [router], stubs: STUB_KERANGKA }, attachTo: document.body })
  await flushPromises()
  return { w, router }
}

const periode = { kode: 'semua', label: 'Semua periode', dari: null, sampai: null }
const POLA_PANJANG = 'Menjadi perantara untuk memperoleh keuntungan dengan kewenangan orang lain'

const operasional = (): DashboardOperasional => ({
  jenis: 'operasional',
  periode,
  unit: null,
  pilihan_unit: [{ id: 12, nama: 'Deputi Bidang Contoh' }],
  cakupan: 14,
  kpi: { teregistrasi: 14, berjalan: 6, selesai: 6, tidak_dilanjutkan: 2, lewat_tenggat: 1 },
  per_tahap: Array.from({ length: 9 }, (_, i) => ({ tahap: i + 1, label: `Tahap ${i + 1}`, jumlah: i === 0 ? 2 : 0 })),
  jenis_keputusan: { ringan: 2, sedang: 1, berat: 1, sanksi_moral: 0, tidak_terbukti: 3, total: 7 },
  ketepatan_waktu: { tahap_selesai: 40, tepat_waktu: 36, persen: 90, median_hari_kerja: 31, median_dari: 9 },
  pola: [
    { kode: 1, label: POLA_PANJANG, jumlah: 2 },
    { kode: 0, label: 'Di luar Tabel 1', jumlah: 1 },
  ],
  pola_lainnya_uraian: ['Menggunakan kendaraan dinas untuk keperluan pribadi'],
  tren: [
    { bulan: '2026-11', masuk: 3, diputus: 1 },
    { bulan: '2026-12', masuk: 2, diputus: 0 },
  ],
  upaya_administratif: { diajukan: 3, menguatkan: 1, mengubah: 1, membatalkan: 0, tidak_dapat_diterima: 1, belum_diputus: 0 },
  kepatuhan_eksekusi: { sdm_selesai: 3, sdm_total: 4, blokir_aktif: 2, potongan_tepat: 1, potongan_total: 2, koreksi_pemulihan: 1 },
})

const anonim = (): DashboardAnonim => ({
  jenis: 'anonim',
  periode: { kode: 'tahun-2026', label: 'Tahun 2026', dari: '2026-01-01', sampai: '2026-12-31' },
  teregistrasi: '12',
  selesai: '<5',
  keputusan_ditetapkan: '7',
  keputusan_per_tingkat: { ringan: '<5', sedang: '<5', berat: '<5', tidak_terbukti: '<5' },
})

beforeEach(() => {
  resetDisiplin()
  vi.clearAllMocks()
  svc.saya.mockResolvedValue({ peran: ['pic'], menu_petugas: true, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 0 })
})
afterEach(() => {
  document.body.innerHTML = ''
  resetDisiplin()
})
enableAutoUnmount(afterEach)

describe('fungsi bantu irisan 4', () => {
  it('opsi periode: semua hanya untuk PIC, urutan [P perOpts] lalu tahun sebelumnya sampai 2020', () => {
    const pic = opsiPeriode(2026, true)
    expect(pic.slice(0, 4).map((o) => o.value)).toEqual(['semua', 'tahun-2026', 'semester-2-2026', 'semester-1-2026'])
    expect(pic.at(-1)).toEqual({ value: 'semester-1-2020', label: 'Semester I 2020' })
    expect(opsiPeriode(2026, false).some((o) => o.value === 'semua')).toBe(false)
  })

  it('teks periode keuangan dan ringkasan perubahan audit', () => {
    expect(teksPeriodeKeuangan({ mulai: '2027-01', akhir: '2027-06', seterusnya: false })).toBe('Januari 2027 – Juni 2027')
    expect(teksPeriodeKeuangan({ mulai: '2027-01', akhir: null, seterusnya: true })).toBe('Januari 2027 dan seterusnya')
    expect(teksPeriodeKeuangan(null)).toBe('—')
    expect(ringkasPerubahan({ sebelum: { tahap: 5 }, sesudah: { tahap: 6, keadaan: 'berjalan' } })).toEqual(['tahap: 5 → 6', 'keadaan: berjalan'])
  })
})

describe('Dashboard Disiplin', () => {
  it('PIC: KPI, bar per tahap dengan teks angka yang sama, pola panjang lewat tooltip + aria-label, uraian, tren, upaya 4 kategori, tombol unduh', async () => {
    svc.dashboard.mockResolvedValue(operasional())
    await pasang(DashboardView)
    expect(svc.dashboard).toHaveBeenCalledWith(undefined, null)
    expect(teks('[data-testid="disiplin-dashboard-cakupan"]')).toBe('14 kasus')
    expect(teks('[data-testid="disiplin-dashboard-kpi-lewat"]')).toContain('1')
    expect(teks('[data-testid="disiplin-bar-tahap-1"] dd')).toBe('2')
    expect(teks('[data-testid="disiplin-bar-tepat-tepat"] dd')).toBe('90%')
    expect(teks('[data-testid="disiplin-dashboard-median"]')).toBe('31 HK')
    // AC-D10.7: label pola panjang dipendekkan; teks lengkap di aria-label + tooltip, tanpa atribut title.
    const pemicu = q<HTMLButtonElement>('[data-testid="disiplin-bar-pola-1"] dt button')!
    expect(pemicu.getAttribute('aria-label')).toBe(`1 · ${POLA_PANJANG}`)
    expect(pemicu.textContent!.trim().endsWith('…')).toBe(true)
    expect(document.body.innerHTML).not.toMatch(/\stitle="/)
    expect(teks('[data-testid="disiplin-bar-pola-0"] dt')).toBe('Di luar Tabel 1')
    expect(teks('[data-testid="disiplin-dashboard-uraian"]')).toContain('kendaraan dinas')
    expect(sel('[data-testid="disiplin-tren-2026-11"]')).toBe('November 2026 | 3 | 1')
    expect(sel('[data-testid="disiplin-upaya-tidak_dapat_diterima"]')).toBe('Tidak dapat diterima | 1')
    expect(sel('[data-testid="disiplin-kepatuhan-sdm"]')).toBe('Eksekusi SDM selesai | 3 / 4')
    expect(q('[data-testid="disiplin-dashboard-unduh"]')!.getAttribute('href')).toBe('/disiplin/laporan')
    expect(q('[data-testid="disiplin-dashboard-unit"]')).not.toBeNull()
  })

  it('PIC: mengganti periode dan unit memuat ulang dengan parameter', async () => {
    svc.dashboard.mockResolvedValue(operasional())
    const { w } = await pasang(DashboardView)
    const pilih = w.findAllComponents(UiSelect)
    pilih[0]!.vm.$emit('update:modelValue', 'semester-1-2026')
    await flushPromises()
    expect(svc.dashboard).toHaveBeenLastCalledWith('semester-1-2026', null)
    pilih[1]!.vm.$emit('update:modelValue', '12')
    await flushPromises()
    expect(svc.dashboard).toHaveBeenLastCalledWith('semester-1-2026', 12)
  })

  it('AC-D10.5 G/K: versi anonim tanpa saringan unit, tombol unduh, maupun kartu operasional; "<5" apa adanya', async () => {
    svc.saya.mockResolvedValue({ peran: ['keuangan'], menu_petugas: true, menu_pegawai: false, menu_pengaturan: false, jumlah_tugas: 0 })
    svc.dashboard.mockResolvedValue(anonim())
    const { w } = await pasang(DashboardView)
    expect(q('[data-testid="disiplin-dashboard-unit"]')).toBeNull()
    expect(q('[data-testid="disiplin-dashboard-unduh"]')).toBeNull()
    expect(q('[data-testid="disiplin-dashboard-tahap"]')).toBeNull()
    expect(q('[data-testid="disiplin-dashboard-pola"]')).toBeNull()
    expect(teks('[data-testid="disiplin-dashboard-anonim-selesai"]')).toContain('<5')
    expect(sel('[data-testid="disiplin-tingkat-ringan"]')).toBe('Ringan | <5')
    expect(teks('[data-testid="disiplin-dashboard-catatan-anonim"]')).toContain('“<5”')
    // Opsi periode G/K tanpa "Semua periode" (server menolak 422).
    const opsi = w.findComponent(UiSelect).props('options') as { value: string }[]
    expect(opsi.some((o) => o.value === 'semua')).toBe(false)
  })
})

describe('Unduh Laporan & Laporan Semester', () => {
  it('pratinjau anonim + unduh XLSX dengan periode terpilih', async () => {
    svc.laporanAnonim.mockResolvedValue({
      periode: { kode: 'tahun-2026', label: 'Tahun 2026', dari: '2026-01-01', sampai: '2026-12-31' },
      indikator: [
        { kode: 'teregistrasi', label: 'Kasus teregistrasi', nilai: '12', definisi: 'Pengaduan dan temuan yang mendapat nomor kasus' },
        { kode: 'tepat_waktu', label: 'Tahap selesai tepat waktu', nilai: '—', definisi: 'Tahap yang selesai dalam batas parameter' },
      ],
    })
    const berkas = { blob: new Blob(['x']), nama: 'statistik.xlsx' }
    svc.unduhLaporanAnonim.mockResolvedValue(berkas)
    const { w } = await pasang(LaporanAnonimView, '/disiplin/laporan')
    const tahun = new Date().getFullYear()
    expect(svc.laporanAnonim).toHaveBeenCalledWith(`tahun-${tahun}`)
    expect(teks('[data-testid="disiplin-laporan-tepat_waktu"]')).toContain('—')
    w.findComponent({ name: 'UiExportMenu' }).vm.$emit('select', 'xlsx', 'xlsx')
    await flushPromises()
    expect(svc.unduhLaporanAnonim).toHaveBeenCalledWith(`tahun-${tahun}`, 'xlsx')
    expect(vi.mocked(simpanBerkas)).toHaveBeenCalledWith(berkas)
    expect(teks('[data-testid="disiplin-laporan-pesan"]')).toContain('Jejak Audit')
  })

  it('laporan semester: indikator luar sistem tampil catatannya; unduh PDF', async () => {
    svc.laporanSemester.mockResolvedValue({
      semester: 1,
      tahun: 2026,
      dari: '2026-01-01',
      sampai: '2026-06-30',
      indikator: [
        { acuan: 'F.3', kode: 'penugasan_berisiko', label: 'Kepatuhan penugasan berisiko', nilai: null, data: null, rincian: null, catatan: 'Dilengkapi manual oleh Biro SDMO.' },
        { acuan: 'F.3', kode: 'laporan_per_sumber', label: 'Jumlah dan jenis laporan', nilai: '5', data: { jumlah: 5 }, rincian: [{ kode: 1, label: 'WBS Kemenpar', jumlah: 2 }], catatan: null },
      ],
    })
    svc.unduhLaporanSemester.mockResolvedValue({ blob: new Blob(['x']), nama: 'semester.pdf' })
    const { w } = await pasang(LaporanSemesterView, '/disiplin/laporan-semester')
    expect(teks('[data-testid="disiplin-semester-penugasan_berisiko"]')).toContain('Dilengkapi manual')
    expect(teks('[data-testid="disiplin-semester-laporan_per_sumber"]')).toContain('WBS Kemenpar: 2')
    w.findComponent({ name: 'UiExportMenu' }).vm.$emit('select', 'pdf', 'pdf')
    await flushPromises()
    const [semester, tahun, format] = svc.unduhLaporanSemester.mock.calls[0]!
    expect([semester === 1 || semester === 2, tahun, format]).toEqual([true, new Date().getFullYear(), 'pdf'])
  })
})

describe('Validasi Promosi/Mutasi', () => {
  const pegawai = { nip: '199001012020011001', nama: 'Budi Contoh, S.T.', jabatan: 'Analis', unit: 'Biro Contoh' }
  const validasi = (u: Partial<Validasi> = {}): Validasi => ({
    pegawai,
    jenis: 'promosi',
    hasil: 'tidak_dapat_diproses',
    butir: [
      { kode: 'status_hukuman', label: 'Status hukuman', status: 'diblokir', rincian: [{ nomor_kasus: 'DT-2026-0007', hukuman: 'Penurunan pangkat', akhir: '2027-12-31' }], dasar: 'SK E.2.b' },
      { kode: 'pembelajaran_integritas', label: 'Kelulusan Pembelajaran Integritas', status: 'data_belum_tersedia', rincian: [], dasar: 'SK E.2.a' },
    ],
    peringatan: [],
    pemberitahuan: 'Usulan promosi belum dapat diproses karena sedang menjalani hukuman disiplin (DT-2026-0007).',
    catatan: 'Pemblokiran adalah kontrol kelayakan administratif (SK E.2.c).',
    ...u,
  })

  it('pilih pegawai → hasil tidak dapat diproses + pemberitahuan; Catat lewat ConfirmDialog → POST', async () => {
    svc.kartuTerlapor.mockResolvedValue({} as never)
    svc.validasi.mockResolvedValue(validasi())
    svc.catatValidasi.mockResolvedValue({ id: 1, jenis: 'promosi', hasil: 'tidak_memenuhi', alasan: 'x', dicatat_pada: '2026-12-28T00:00:00Z', validasi: validasi() })
    const { w } = await pasang(ValidasiView, '/disiplin/validasi')
    w.findComponent(PilihPegawaiDisiplin).vm.$emit('update:pegawai', pegawai)
    await flushPromises()
    expect(svc.validasi).toHaveBeenCalledWith(pegawai.nip, 'promosi')
    expect(teks('[data-testid="disiplin-validasi-hasil-badge"]')).toBe('Tidak dapat diproses lebih lanjut')
    expect(teks('[data-testid="disiplin-validasi-butir-status_hukuman"]')).toContain('s.d. 31 Des 2027')
    expect(teks('[data-testid="disiplin-validasi-pemberitahuan"]')).toContain('SK E.2.f')
    q<HTMLButtonElement>('[data-testid="disiplin-validasi-catat"]')!.click()
    await flushPromises()
    expect(svc.catatValidasi).not.toHaveBeenCalled()
    tombol('Ya, lanjutkan')!.click()
    await flushPromises()
    expect(svc.catatValidasi).toHaveBeenCalledWith(pegawai.nip, 'promosi')
    expect(teks('[data-testid="disiplin-validasi-pesan"]')).toContain('tidak memenuhi')
  })

  it('penugasan berisiko: dapat diproses dengan catatan + peringatan; Catat aktif (DBV-510) lewat ConfirmDialog → POST', async () => {
    svc.kartuTerlapor.mockResolvedValue({} as never)
    const berisiko = validasi({ jenis: 'penugasan_berisiko', hasil: 'dapat_diproses_dengan_catatan', pemberitahuan: null, peringatan: ['Pegawai sedang menjalani hukuman; usulan tetap dapat diproses dengan catatan PIC.'] })
    svc.validasi.mockResolvedValue(berisiko)
    svc.catatValidasi.mockResolvedValue({ id: 2, jenis: 'penugasan_berisiko', hasil: 'memenuhi', alasan: 'Peringatan: pegawai sedang menjalani hukuman.', dicatat_pada: '2026-12-28T00:00:00Z', validasi: berisiko })
    const { w } = await pasang(ValidasiView, '/disiplin/validasi')
    w.findComponent(PilihPegawaiDisiplin).vm.$emit('update:pegawai', pegawai)
    w.findAllComponents(UiSelect).at(-1)!.vm.$emit('update:modelValue', 'penugasan_berisiko')
    await flushPromises()
    expect(svc.validasi).toHaveBeenLastCalledWith(pegawai.nip, 'penugasan_berisiko')
    expect(teks('[data-testid="disiplin-validasi-hasil-badge"]')).toBe('Dapat diproses dengan catatan')
    expect(teks('[data-testid="disiplin-validasi-peringatan"]')).toContain('catatan PIC')
    const catat = q<HTMLButtonElement>('[data-testid="disiplin-validasi-catat"]')!
    expect(catat.getAttribute('aria-disabled')).toBeNull()
    expect(catat.disabled).toBe(false)
    catat.click()
    await flushPromises()
    expect(svc.catatValidasi).not.toHaveBeenCalled()
    tombol('Ya, lanjutkan')!.click()
    await flushPromises()
    expect(svc.catatValidasi).toHaveBeenCalledWith(pegawai.nip, 'penugasan_berisiko')
    expect(teks('[data-testid="disiplin-validasi-pesan"]')).toContain('memenuhi')
  })
})

describe('Kasus Berdampak Keuangan', () => {
  it('4 KPI, baris dengan periode + status, tombol ikon Buka ke Detail Kasus', async () => {
    const data: HalamanKeuangan = {
      kpi: { perlu_tindak_lanjut: 1, potongan_berjalan: 2, menunggu_tanggal_efektif: 1, tepat_periode: { tepat: 3, total: 4 } },
      items: [
        {
          id: 7,
          nomor: 'DT-2026-0007',
          tahap: 8,
          keadaan: 'berjalan',
          terlapor: { nama: 'Budi Contoh, S.T.', unit: 'Biro Contoh' },
          hukuman: { nama: 'Pemotongan tunjangan kinerja 25% selama 6 bulan', persen_tunkin: 25, masa_bulan: 6 },
          dampak_keuangan: 'Pemotongan tunjangan kinerja 25% selama 6 bulan',
          tgl_efektif: '2027-01-15',
          periode: { mulai: '2027-01', akhir: '2027-06', seterusnya: false },
          status: 'perlu_tindak_lanjut',
          status_label: 'Perlu tindak lanjut (Tahap 8)',
        },
      ],
      total: 1,
      page: 1,
      per_page: 20,
    }
    svc.keuangan.mockResolvedValue(data)
    const { router } = await pasang(KeuanganView, '/disiplin/keuangan')
    expect(teks('[data-testid="disiplin-keu-kpi-tepat"]')).toContain('3 / 4')
    // CR-410 (butir B): istilah KPI potongan/penyesuaian dan tindak lanjut.
    expect(teks('[data-testid="disiplin-keu-kpi-berjalan"]')).toContain('Potongan/penyesuaian berjalan')
    expect(teks('[data-testid="disiplin-keu-kpi-tepat"]')).toContain('Tindak lanjut dimulai tepat periode')
    expect(teks('[data-testid="disiplin-keu-baris-7"]')).toContain('Januari 2027 – Juni 2027')
    expect(teks('[data-testid="disiplin-keu-baris-7"]')).toContain('Perlu tindak lanjut (Tahap 8)')
    const buka = q<HTMLButtonElement>('[data-testid="disiplin-keu-buka-7"]')!
    expect(buka.getAttribute('aria-label')).toBe('Buka DT-2026-0007')
    buka.click()
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/disiplin/kasus/7')
  })
})

describe('Jejak Audit', () => {
  it('daftar + panel filter (UiDrawer) → parameter, chip aktif dapat dihapus', async () => {
    svc.audit.mockResolvedValue({
      items: [{ id: 901, waktu: '2026-12-28T03:15:00Z', pengguna: { id: 5, nama: 'Dewi Contoh', nip: '198001012006041009' }, entitas: 'dis_kasus', entitas_id: '7', event: 'update', sebelum: { tahap: 5 }, sesudah: { tahap: 6 } }],
      pilihan_jenis: [{ kode: 'dis_kasus', label: 'Kasus' }],
      total: 1,
      page: 1,
      per_page: 20,
    })
    const { w } = await pasang(AuditView, '/disiplin/audit')
    expect(teks('[data-testid="disiplin-audit-baris-901"]')).toContain('Mengubah kasus')
    expect(teks('[data-testid="disiplin-audit-baris-901"]')).toContain('tahap: 5 → 6')
    q<HTMLButtonElement>('[data-testid="disiplin-audit-filter"]')!.click()
    await flushPromises()
    const panel = w.findComponent({ name: 'UiDrawer' })
    panel.findAllComponents(UiSelect)[0]!.vm.$emit('update:modelValue', 'dis_kasus')
    await flushPromises()
    tombol('Terapkan')!.click()
    await flushPromises()
    expect(svc.audit).toHaveBeenLastCalledWith(expect.objectContaining({ jenis: 'dis_kasus', page: 1 }))
    const chip = q('[data-testid="disiplin-audit-chip-jenis"]')!
    expect(chip.textContent).toContain('Jenis: Kasus')
    chip.querySelector('button')!.click()
    await flushPromises()
    expect(svc.audit).toHaveBeenLastCalledWith(expect.objectContaining({ jenis: '' }))
  })
})
