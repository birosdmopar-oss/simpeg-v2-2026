/**
 * Halaman cetak laporan (CR-225, putusan Horii 08-12): data `GET statistik/{jenis}` dengan lingkup dari query, judul +
 * lingkup + "Periode: <tanggal Indonesia>", grafik hanya untuk 6 tipe, tabel + Subtotal/Persentase, Detil JF pohon +
 * Grand Total, A4 lanskap untuk Strata Pendidikan, cetak otomatis sekali (kecuali Detil JF), bar Cetak/Tutup, kop belum
 * ada (slot kosong), rute hanya 8 tipe ber-cetak.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

vi.mock('@/lib/axios', () => ({ api: { get: vi.fn() }, isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'status' in v && 'original' in v }))

import { api } from '@/lib/axios'

import { laporanRoutes } from '../routes.laporan'
import { LAPORAN_CETAK, LAPORAN_ROLES, type DetailJfData, type StatistikData } from '../types'
import LaporanCetakPage from '../views/LaporanCetakPage.vue'

const get = vi.mocked(api.get)

const matriks = (jenis: StatistikData['jenis'], extra: Partial<StatistikData> = {}): StatistikData => ({
  jenis,
  judul: `Formasi ${jenis}`,
  lingkup: { tipe: 'satker', id: 31, nama: 'Satker Uji' },
  label_kategori: 'Satuan Kerja',
  kategori: [{ id: '31', label: 'Satker Uji' }],
  seri: [{ key: 'a', label: 'Seri A' }, { key: 'b', label: 'Seri B' }],
  baris: [{ kategori_id: '31', label: 'Satker Uji', nilai: [3, 1], total: 4 }],
  subtotal: [3, 1],
  total: 4,
  periode: '2026-12-08',
  cache: { hit: false, ttl: 900 },
  ...extra,
})

const POHON: DetailJfData = {
  jenis: 'detail-jf',
  judul: 'Detil Jabatan Fungsional',
  lingkup: { tipe: 'kementerian', id: null, nama: 'Kementerian Uji' },
  kolom: ['PNS', 'PPPK', 'TOTAL'],
  kelompok: [{ label: 'Analis', pns: 5, pppk: 1, total: 6, jabatan: [{ label: 'Analis Kebijakan', pns: 5, pppk: 1, total: 6 }] }],
  grand_total: { pns: 5, pppk: 1, total: 6 },
  periode: '2026-12-08',
  cache: { hit: false, ttl: 900 },
}

let cetak: ReturnType<typeof vi.spyOn>

beforeEach(() => {
  vi.useFakeTimers()
  cetak = vi.spyOn(window, 'print').mockImplementation(() => {})
  get.mockReset()
})
afterEach(() => {
  cetak.mockRestore()
  vi.useRealTimers()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

/** `kop`: objek kop (CR-238) atau 'gagal' (endpoint kop galat → halaman tanpa kop). */
async function pasang(path: string, data: unknown, kop: unknown = 'gagal') {
  get.mockImplementation(((url: string) => {
    if (url === '/statistik/kop') {
      return kop === 'gagal'
        ? Promise.reject({ status: 500, message: 'x', errors: null, isNetworkError: false, original: {} })
        : Promise.resolve({ data: { lingkup: { tipe: 'kementerian', id: null, nama: 'K' }, kop }, headers: {} })
    }
    return Promise.resolve({ data, headers: {} })
  }) as never)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }, ...laporanRoutes] })
  await router.push(path)
  await router.isReady()
  const w = mount(LaporanCetakPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return w
}

describe('LaporanCetakPage', () => {
  it('memuat statistik dengan lingkup dari query; judul + lingkup + "Periode: 08 Desember 2026" (dateToUserFull_local2); tabel + SUBTOTAL; tanpa kop', async () => {
    const w = await pasang('/laporan/eselon/cetak?lingkup=satker&id=31', matriks('eselon'))
    expect(get).toHaveBeenCalledWith('/statistik/eselon', { params: { lingkup: 'satker', id: '31' } })
    expect(w.get('[data-testid="laporan-cetak-judul"]').text()).toContain('Formasi eselon')
    expect(w.get('[data-testid="laporan-cetak-judul"]').text()).toContain('Satker Uji')
    expect(w.get('[data-testid="laporan-cetak-periode"]').text()).toBe('Periode: 08 Desember 2026')
    expect(w.get('[data-testid="laporan-cetak-subtotal"]').findAll('th').map((t) => t.text())).toEqual(['SUBTOTAL', '3', '1', '4'])
    expect(w.find('[data-testid="laporan-kop"]').exists()).toBe(false)
    expect(w.find('[data-testid="laporan-cetak-grafik"]').exists()).toBe(true)
  })

  it('cetak otomatis sekali setelah data (dan grafik) siap', async () => {
    await pasang('/laporan/agama/cetak', matriks('agama'))
    expect(cetak).not.toHaveBeenCalled()
    await vi.advanceTimersByTimeAsync(800)
    expect(cetak).toHaveBeenCalledTimes(1)
    await vi.advanceTimersByTimeAsync(5000)
    expect(cetak).toHaveBeenCalledTimes(1)
  })

  it('Detil JF (Q2 ikut legacy): pohon + Grand Total, tanpa grafik, TIDAK cetak otomatis', async () => {
    const w = await pasang('/laporan/detail-jf/cetak', POHON)
    expect(w.get('[data-testid="laporan-cetak-pohon"]').text()).toContain('Analis Kebijakan')
    expect(w.get('[data-testid="laporan-cetak-grand-total"]').findAll('th').map((t) => t.text())).toEqual(['GRAND TOTAL', '5', '1', '6'])
    expect(w.find('[data-testid="laporan-cetak-grafik"]').exists()).toBe(false)
    await vi.advanceTimersByTimeAsync(5000)
    expect(cetak).not.toHaveBeenCalled()
  })

  it('Strata Pendidikan: A4 lanskap tanpa grafik', async () => {
    const w = await pasang('/laporan/pendidikan/cetak', matriks('pendidikan'))
    expect(w.get('section').attributes('data-orientasi')).toBe('lanskap')
    expect(w.find('[data-testid="laporan-cetak-grafik"]').exists()).toBe(false)
  })

  it('Kinerja: baris Persentase (format legacy "24,69%")', async () => {
    const w = await pasang('/laporan/kinerja/cetak', matriks('kinerja', { persentase: [75.31, 24.69, 100], periode_bkn: null }))
    expect(w.get('[data-testid="laporan-cetak-persentase"]').findAll('th').map((t) => t.text())).toEqual(['PERSENTASE', '75,31%', '24,69%', '100%'])
  })

  it('bar Cetak/Tutup: Cetak memanggil window.print, Tutup menutup tab', async () => {
    const tutup = vi.spyOn(window, 'close').mockImplementation(() => {})
    const w = await pasang('/laporan/detail-jf/cetak', POHON)
    await w.get('[data-testid="laporan-cetak-cetak"]').trigger('click')
    expect(cetak).toHaveBeenCalledTimes(1)
    await w.get('[data-testid="laporan-cetak-tutup"]').trigger('click')
    expect(tutup).toHaveBeenCalledTimes(1)
    expect(w.get('[data-testid="laporan-cetak-bar"]').classes()).toContain('no-print')
    tutup.mockRestore()
  })

  it('galat server → pesan + Coba lagi, tidak cetak otomatis', async () => {
    get.mockRejectedValueOnce({ status: 500, message: 'x', errors: null, isNetworkError: false, original: {} })
    const router = createRouter({ history: createMemoryHistory(), routes: laporanRoutes })
    await router.push('/laporan/eselon/cetak')
    const w = mount(LaporanCetakPage, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    expect(w.find('[data-testid="laporan-cetak-failure"]').exists()).toBe(true)
    await vi.advanceTimersByTimeAsync(2000)
    expect(cetak).not.toHaveBeenCalled()
    get.mockResolvedValue({ data: matriks('eselon'), headers: {} } as never)
    await w.get('[data-testid="laporan-cetak-coba-lagi"]').trigger('click')
    await flushPromises()
    expect(w.find('[data-testid="laporan-cetak-tabel"]').exists()).toBe(true)
  })
})

describe('routes.laporan (CR-225)', () => {
  const router = createRouter({ history: createMemoryHistory(), routes: laporanRoutes })

  it('rute cetak hanya untuk 8 tipe ber-cetak; Golongan/Usia/Fungsional tidak punya halaman cetak', () => {
    for (const t of LAPORAN_CETAK) expect(router.resolve(`/laporan/${t}/cetak`).name).toBe('laporan-cetak')
    for (const t of ['golongan', 'usia', 'fungsional']) expect(router.resolve(`/laporan/${t}/cetak`).name).not.toBe('laporan-cetak')
    expect(LAPORAN_CETAK).toHaveLength(8)
  })

  it('rute laporan menerima 11 tipe; meta role sama (1/3/4/5/8) di kedua rute', () => {
    for (const t of ['unit-kerja', 'fungsional', 'detail-jf', 'agama', 'kinerja']) expect(router.resolve(`/laporan/${t}`).name).toBe('laporan')
    for (const r of laporanRoutes) expect(r.meta?.roles).toEqual(LAPORAN_ROLES)
  })
})

describe('LaporanCetakPage — teks & header legacy (CR-225 R1)', () => {
  it.each([
    ['unit-kerja', 'JENIS PEGAWAI'],
    ['jenis-kelamin', 'JENIS KELAMIN'],
    ['eselon', 'JABATAN STRUKTURAL'],
    ['pendidikan', 'STRATA PENDIDIKAN'],
    ['jabatan', 'JABATAN PEGAWAI'],
    ['agama', 'AGAMA'],
    ['kinerja', 'NILAI KINERJA'],
  ] as const)('%s: header grup "%s" (colspan seri + TOTAL), NO & kategori rowspan 2, teks literal huruf besar', async (tipe, grup) => {
    const w = await pasang(`/laporan/${tipe}/cetak`, matriks(tipe))
    const baris = w.get('[data-testid="laporan-cetak-header-grup"]')
    const th = baris.findAll('th')
    expect(th.map((t) => t.text())).toEqual(['NO', 'Satuan Kerja', grup])
    expect(th[0]!.attributes('rowspan')).toBe('2')
    expect(th[2]!.attributes('colspan')).toBe('3')
    expect(w.get('[data-testid="laporan-cetak-tabel"]').findAll('thead tr')[1]!.findAll('th').map((t) => t.text())).toEqual(['Seri A', 'Seri B', 'TOTAL'])
  })

  it('Detil JF: header literal legacy NO | JABATAN FUNGSIONAL | PNS | PPPK | GRAND TOTAL tanpa header grup', async () => {
    const w = await pasang('/laporan/detail-jf/cetak', POHON)
    expect(w.find('[data-testid="laporan-cetak-header-grup"]').exists()).toBe(false)
    expect(w.get('[data-testid="laporan-cetak-pohon"]').findAll('thead th').map((t) => t.text())).toEqual(['NO', 'JABATAN FUNGSIONAL', 'PNS', 'PPPK', 'GRAND TOTAL'])
  })
})

describe('LaporanCetakPage — kop CR-238', () => {
  const LOGO = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='
  const KOP = { baris1: 'KEMENTERIAN CONTOH', baris2: 'SATKER CONTOH', alamat: ['Jalan Contoh No. 1', 'Kota Contoh'], logo_kiri: LOGO, logo_kanan: null }

  it('memanggil statistik/kop dengan lingkup yang sama; kop seragam: logo kiri, baris 1–2, alamat per baris, garis 1 pt', async () => {
    const w = await pasang('/laporan/eselon/cetak?lingkup=satker&id=31', matriks('eselon'), KOP)
    expect(get).toHaveBeenCalledWith('/statistik/kop', { params: { lingkup: 'satker', id: '31' } })
    const kop = w.get('[data-testid="laporan-kop"]')
    expect(kop.get('[data-testid="laporan-kop-baris1"]').text()).toBe('KEMENTERIAN CONTOH')
    expect(kop.get('[data-testid="laporan-kop-baris2"]').text()).toBe('SATKER CONTOH')
    expect(kop.findAll('.kop-alamat').map((a) => a.text())).toEqual(['Jalan Contoh No. 1', 'Kota Contoh'])
    expect(kop.get('[data-testid="laporan-kop-logo-kiri"]').attributes('src')).toBe(LOGO)
    expect(kop.find('[data-testid="laporan-kop-logo-kanan"]').exists()).toBe(false)
    expect(kop.find('[data-testid="laporan-kop-garis"]').exists()).toBe(true)
    // Kop berada di atas judul (urutan legacy print/<v>.php:179-181).
    const urutan = [...w.element.querySelectorAll('[data-testid="laporan-kop"], [data-testid="laporan-cetak-judul"]')].map((e) => e.getAttribute('data-testid'))
    expect(urutan).toEqual(['laporan-kop', 'laporan-cetak-judul'])
  })

  it('kementerian: baris 2 kosong tidak dirender', async () => {
    const w = await pasang('/laporan/unit-kerja/cetak', matriks('unit-kerja'), { ...KOP, baris2: '' })
    expect(w.find('[data-testid="laporan-kop-baris2"]').exists()).toBe(false)
  })

  it('kop gagal dimuat → halaman tetap jalan tanpa kop dan tanpa teks tambahan; cetak otomatis tetap', async () => {
    const w = await pasang('/laporan/agama/cetak', matriks('agama'), 'gagal')
    expect(w.find('[data-testid="laporan-kop"]').exists()).toBe(false)
    expect(w.find('[data-testid="laporan-cetak-failure"]').exists()).toBe(false)
    expect(w.find('[role="alert"]').exists()).toBe(false)
    expect(w.find('[data-testid="laporan-cetak-tabel"]').exists()).toBe(true)
    await vi.advanceTimersByTimeAsync(800)
    expect(cetak).toHaveBeenCalledTimes(1)
  })

  it('cetak otomatis menunggu kop: selama kop belum dijawab, halaman belum dicetak', async () => {
    let lepasKop: (v: unknown) => void = () => {}
    get.mockImplementation(((url: string) =>
      url === '/statistik/kop' ? new Promise((r) => (lepasKop = r)) : Promise.resolve({ data: matriks('eselon'), headers: {} })) as never)
    const router = createRouter({ history: createMemoryHistory(), routes: laporanRoutes })
    await router.push('/laporan/eselon/cetak')
    const w = mount(LaporanCetakPage, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    await vi.advanceTimersByTimeAsync(3000)
    expect(cetak).not.toHaveBeenCalled()
    expect(w.find('[data-testid="laporan-cetak-tabel"]').exists()).toBe(false)
    lepasKop({ data: { lingkup: { tipe: 'kementerian', id: null, nama: 'K' }, kop: KOP }, headers: {} })
    await flushPromises()
    expect(w.find('[data-testid="laporan-kop"]').exists()).toBe(true)
    await vi.advanceTimersByTimeAsync(800)
    expect(cetak).toHaveBeenCalledTimes(1)
  })
})
