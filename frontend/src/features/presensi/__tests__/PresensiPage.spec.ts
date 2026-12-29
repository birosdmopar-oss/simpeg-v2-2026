/**
 * PresensiPage (D-02, AC-FE.1, AC-FE.8): status lokasi tervisualisasi sebelum submit (izin, koordinat, akurasi, putusan
 * server dalam/luar radius, jarak, indikator radius); tombol masuk/pulang mengikuti `boleh_*` server dan — bila
 * `wajib_geofence` — putusan `cek-lokasi` server (FE tidak menghitung jarak sebagai penentu); `cek-lokasi` hanya bila
 * bergeser > 15 m / akurasi berubah / putusan > 60 detik / dipaksa (CR-324); koordinat dikirim di body; 422 server ditampilkan. Payload memakai angka/boolean string (MySQLi).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'status' in v && 'original' in v,
}))

import { Role } from '@/features/auth/types'
import { api } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import PresensiPage from '../views/PresensiPage.vue'
import { UiMonthPicker, UiPagination, useToast } from '@/shared/ui'

const get = vi.mocked(api.get)
const post = vi.mocked(api.post)
const ok = <T>(data: T) => Promise.resolve({ data, headers: {} })
const gagal = (status: number, message = 'x') => Promise.reject({ status, message, errors: null, isNetworkError: false, original: {} })

const HARI_INI = (o: Record<string, unknown> = {}) => ({
  tanggal_lokal: '2026-10-28', jam_lokal: '07:10:05', zonasi_menit: '0',
  jendela: { masuk: ['04:00:00', '12:30:59'], pulang: ['12:31:00', '23:59:59'] },
  boleh_masuk: '1', boleh_pulang: '0', presensi: null, wajib_geofence: '1',
  lokasi: [{ id_lokasi_presensi: '3', nama_lokasi: 'Kantor Pusat', latitude: '-6.2', longitude: '106.8', radius: '56' }],
  ...o,
})
const RIWAYAT = { bulan: '2026-10', total: '1', page: '1', per_page: '20', items: [{ tgl: '2026-10-27', jam_masuk: '07:00:00', jam_pulang: '16:05:00', sumber: '2' }] }

type Sukses = (p: { coords: { latitude: number; longitude: number; accuracy: number } }) => void
type Gagal = (e: { code: number }) => void
let geoPanggil = 0
let geoMode: 'izin' | 'tolak' = 'izin'

/** CR-324: posisi perangkat uji (bisa digeser per test). */
const posisiUji = { lat: -6.2001, lon: 106.8001, akurasi: 15.7 }

function pasangGeolokasi(): void {
  geoPanggil = 0
  posisiUji.lat = -6.2001
  posisiUji.lon = 106.8001
  posisiUji.akurasi = 15.7
  Object.defineProperty(navigator, 'geolocation', {
    configurable: true,
    value: {
      getCurrentPosition: (s: Sukses, e: Gagal) => {
        geoPanggil += 1
        if (geoMode === 'tolak') e({ code: 1 })
        else s({ coords: { latitude: posisiUji.lat, longitude: posisiUji.lon, accuracy: posisiUji.akurasi } })
      },
    },
  })
}

function server(hariIni = HARI_INI(), cek: Record<string, unknown> = { wajib_geofence: true, dalam_radius: '1', lokasi_terdekat: { id: '3', nama: 'Kantor Pusat', radius: '56', jarak_m: '16' } }): void {
  get.mockImplementation(((url: string) => (url === '/presensi/saya/hari-ini' ? ok(hariIni) : url === '/presensi/saya' ? ok(RIWAYAT) : gagal(404))) as never)
  post.mockImplementation(((url: string) => (url === '/presensi/cek-lokasi' ? ok(cek) : gagal(404))) as never)
}

async function mountPage() {
  loginAs(Role.PEGAWAI)
  const router = createShellRouter()
  router.addRoute({ path: '/presensi', name: 'presensi-saya', component: { render: () => null } })
  await router.push('/presensi')
  await router.isReady()
  const wrapper = mount(PresensiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  await flushPromises()
  return wrapper
}

const testid = (id: string) => document.body.querySelector<HTMLElement>(`[data-testid="${id}"]`)
const tombol = (id: string) => testid(id) as HTMLButtonElement
const cekDipanggil = () => post.mock.calls.filter(([url]) => url === '/presensi/cek-lokasi').length

beforeEach(() => {
  useToast().clear()
  vi.useFakeTimers({ shouldAdvanceTime: true })
  get.mockReset()
  post.mockReset()
  geoMode = 'izin'
  pasangGeolokasi()
})
afterEach(() => {
  document.body.innerHTML = ''
  vi.useRealTimers()
})
enableAutoUnmount(afterEach)

describe('PresensiPage — status lokasi & tombol', () => {
  it('panel lokasi sebelum submit: izin, koordinat, akurasi, putusan server + indikator radius; Rekam Masuk aktif', async () => {
    server()
    await mountPage()

    expect(testid('presensi-izin')?.textContent).toContain('Diizinkan')
    expect(testid('presensi-koordinat')?.textContent).toContain('-6.200100, 106.800100')
    expect(testid('presensi-panel-lokasi')?.textContent).toContain('±16 m')
    expect(testid('presensi-hasil-cek')?.textContent).toContain('Di dalam radius Kantor Pusat')
    expect(testid('presensi-hasil-cek')?.textContent).toContain('radius 56 m')
    expect(testid('indikator-radius')).not.toBeNull()
    expect(testid('indikator-perangkat')).not.toBeNull()

    expect(tombol('presensi-masuk').disabled).toBe(false)
    expect(tombol('presensi-pulang').disabled).toBe(true)
    expect(testid('presensi-alasan-pulang')?.textContent).toContain('12:31–23:59')
  })

  it('wajib geofence + server menyatakan di luar radius → tombol nonaktif dengan alasan teks', async () => {
    server(HARI_INI(), { wajib_geofence: true, dalam_radius: '0', lokasi_terdekat: { id: '3', nama: 'Kantor Pusat', radius: '56', jarak_m: '1112' } })
    await mountPage()
    expect(testid('presensi-hasil-cek')?.textContent).toContain('Di luar radius Kantor Pusat — jarak ±1112 m')
    expect(tombol('presensi-masuk').disabled).toBe(true)
    expect(testid('presensi-alasan-masuk')?.textContent).toContain('di luar radius')
  })

  it('izin lokasi ditolak + wajib geofence → status "Ditolak", pesan, tombol nonaktif, tanpa cek-lokasi', async () => {
    geoMode = 'tolak'
    server()
    await mountPage()
    expect(testid('presensi-izin')?.textContent).toContain('Ditolak')
    expect(testid('presensi-pesan-geo')?.textContent).toContain('Akses lokasi ditolak')
    expect(tombol('presensi-masuk').disabled).toBe(true)
    expect(cekDipanggil()).toBe(0)
  })

  it('tidak wajib geofence → tombol aktif tanpa menunggu putusan lokasi', async () => {
    geoMode = 'tolak'
    server(HARI_INI({ wajib_geofence: '0', lokasi: [] }))
    await mountPage()
    expect(tombol('presensi-masuk').disabled).toBe(false)
    expect(testid('indikator-radius')).toBeNull()
  })

  it('CR-324: geolokasi tetap dibaca tiap 10 detik; perangkat diam → cek-lokasi hanya saat dibuka lalu tiap 60 detik', async () => {
    server()
    await mountPage()
    expect(geoPanggil).toBe(1)
    expect(cekDipanggil()).toBe(1)

    await vi.advanceTimersByTimeAsync(50_000)
    await flushPromises()
    expect(geoPanggil).toBe(6)
    expect(cekDipanggil()).toBe(1)

    await vi.advanceTimersByTimeAsync(10_000)
    await flushPromises()
    expect(geoPanggil).toBe(7)
    expect(cekDipanggil()).toBe(2)
  })

  it('CR-324: bergeser ±20 m → cek-lokasi pada pembacaan berikutnya; geser < 15 m atau akurasi berubah kecil → tidak', async () => {
    server()
    await mountPage()
    expect(cekDipanggil()).toBe(1)

    posisiUji.lat += 0.00005 // ±5,6 m
    posisiUji.akurasi = 20
    await vi.advanceTimersByTimeAsync(10_000)
    await flushPromises()
    expect(cekDipanggil()).toBe(1)

    posisiUji.lat += 0.00018 // ±20 m dari posisi putusan
    await vi.advanceTimersByTimeAsync(10_000)
    await flushPromises()
    expect(cekDipanggil()).toBe(2)
    const [, body] = post.mock.calls.filter(([url]) => url === '/presensi/cek-lokasi').at(-1)!
    expect(body).toMatchObject({ latitude: posisiUji.lat, longitude: posisiUji.lon })

    posisiUji.akurasi = 40 // berubah > 15 m
    await vi.advanceTimersByTimeAsync(10_000)
    await flushPromises()
    expect(cekDipanggil()).toBe(3)
  })

  it('CR-324 R1: putusan terakhir DI LUAR radius → cek di setiap pembacaan GPS (10 detik) walau diam; masuk radius → aturan hemat', async () => {
    let dalam = '0'
    server()
    post.mockImplementation(((url: string) =>
      url === '/presensi/cek-lokasi'
        ? ok({ wajib_geofence: true, dalam_radius: dalam, lokasi_terdekat: { id: '3', nama: 'Kantor Pusat', radius: '56', jarak_m: dalam === '1' ? '16' : '80' } })
        : gagal(404)) as never)
    await mountPage()
    expect(cekDipanggil()).toBe(1)

    await vi.advanceTimersByTimeAsync(10_000)
    await flushPromises()
    expect(cekDipanggil()).toBe(2)
    await vi.advanceTimersByTimeAsync(10_000)
    await flushPromises()
    expect(cekDipanggil()).toBe(3)

    dalam = '1' // pegawai masuk area: putusan berikutnya di dalam radius
    await vi.advanceTimersByTimeAsync(10_000)
    await flushPromises()
    expect(cekDipanggil()).toBe(4)
    await vi.advanceTimersByTimeAsync(30_000)
    await flushPromises()
    expect(cekDipanggil()).toBe(4) // di dalam radius + diam → hemat
  })

  it('CR-324 R1: presensi tidak terikat lokasi (wajib_geofence false) → aturan hemat juga berlaku', async () => {
    server(undefined, { wajib_geofence: false, dalam_radius: '0', lokasi_terdekat: null })
    await mountPage()
    await vi.advanceTimersByTimeAsync(30_000)
    await flushPromises()
    expect(cekDipanggil()).toBe(1)
  })

  it('CR-324: tab tersembunyi → tanpa pembacaan GPS dan tanpa cek-lokasi; terlihat lagi → dibaca segera', async () => {
    server()
    await mountPage()
    expect([geoPanggil, cekDipanggil()]).toEqual([1, 1])

    const keadaan = vi.spyOn(document, 'visibilityState', 'get').mockReturnValue('hidden')
    document.dispatchEvent(new Event('visibilitychange'))
    await vi.advanceTimersByTimeAsync(3 * 60_000)
    await flushPromises()
    expect([geoPanggil, cekDipanggil()]).toEqual([1, 1])

    keadaan.mockReturnValue('visible')
    document.dispatchEvent(new Event('visibilitychange'))
    await flushPromises()
    expect(geoPanggil).toBe(2)
    expect(cekDipanggil()).toBe(2) // putusan terakhir > 60 detik
    await vi.advanceTimersByTimeAsync(10_000)
    expect(geoPanggil).toBe(3)
    keadaan.mockRestore()
  })
})

describe('PresensiPage — rekam & riwayat', () => {
  it('Rekam Masuk mengirim koordinat di body lalu status disegarkan dari server', async () => {
    server()
    await mountPage()
    post.mockImplementation(((url: string) =>
      url === '/presensi/masuk'
        ? ok({ tgl: '2026-10-28', jam_masuk: '07:15:00', jam_pulang: null, id_lokasi_masuk: '3', jarak_m: '16' })
        : ok({ wajib_geofence: true, dalam_radius: '1', lokasi_terdekat: null })) as never)
    get.mockImplementation(((url: string) =>
      url === '/presensi/saya/hari-ini' ? ok(HARI_INI({ boleh_masuk: '0', presensi: { jam_masuk: '07:15:00', jam_pulang: null } })) : ok(RIWAYAT)) as never)

    tombol('presensi-masuk').click()
    await flushPromises()

    expect(post).toHaveBeenCalledWith('/presensi/masuk', { latitude: -6.2001, longitude: 106.8001, akurasi: 15.7 })
    expect(useToast().items.value.map((t) => t.message).join(' | ')).toContain('terekam pukul 07:15')
    expect(testid('presensi-notice')).toBeNull()
    expect(testid('presensi-status-hari-ini')?.textContent).toContain('07:15')
    expect(tombol('presensi-masuk').disabled).toBe(true)
    expect(testid('presensi-alasan-masuk')?.textContent).toContain('sudah terekam pukul 07:15')
  })

  it('422 server saat rekam ditampilkan apa adanya', async () => {
    server()
    await mountPage()
    post.mockImplementation(((url: string) =>
      url === '/presensi/masuk'
        ? gagal(422, 'Anda berada di luar radius lokasi presensi. Lokasi terdekat: Kantor Pusat (jarak ±80 m, radius 56 m).')
        : ok({ wajib_geofence: true, dalam_radius: '0', lokasi_terdekat: { id: '3', nama: 'Kantor Pusat', radius: '56', jarak_m: '80' } })) as never)

    const sebelum = cekDipanggil()
    tombol('presensi-masuk').click()
    await flushPromises()
    expect(useToast().items.value.map((t) => t.message).join(' | ')).toContain('jarak ±80 m, radius 56 m')
    expect(testid('presensi-galat-rekam')).toBeNull()
    // CR-324: rekam ditolak → putusan dipaksa diperbarui langsung (tanpa menunggu 60 detik / pergeseran).
    expect(cekDipanggil()).toBe(sebelum + 1)
  })

  it('CR-387 (U-45): Rekam Masuk ditolak karena sudah terekam di tab lain → tabel riwayat ikut memuat hari itu', async () => {
    server()
    await mountPage()
    expect(testid('presensi-riwayat-2026-10-28')).toBeNull()
    post.mockImplementation(((url: string) =>
      url === '/presensi/masuk' ? gagal(422, 'Presensi masuk hari ini sudah terekam.') : ok({ wajib_geofence: true, dalam_radius: '1', lokasi_terdekat: null })) as never)
    get.mockImplementation(((url: string) =>
      url === '/presensi/saya/hari-ini'
        ? ok(HARI_INI({ boleh_masuk: '0', presensi: { jam_masuk: '07:05:00', jam_pulang: null } }))
        : ok({ ...RIWAYAT, total: '2', items: [{ tgl: '2026-10-28', jam_masuk: '07:05:00', jam_pulang: null, sumber: '1' }, ...RIWAYAT.items] })) as never)

    tombol('presensi-masuk').click()
    await flushPromises()
    expect(testid('presensi-status-hari-ini')?.textContent).toContain('07:05')
    expect(testid('presensi-riwayat-2026-10-28')?.textContent).toContain('07:05')
  })

  it('CR-387 (P-G): Rekam Pulang pertama langsung; berikutnya meminta konfirmasi yang menyebut jam terekam', async () => {
    const pulang = () => post.mock.calls.filter(([url]) => url === '/presensi/pulang').length
    const dialog = () => document.body.querySelector<HTMLElement>('[role="alertdialog"]')
    const klik = async (teks: string) => {
      ;[...dialog()!.querySelectorAll('button')].find((b) => b.textContent?.trim() === teks)!.click()
      await flushPromises()
    }
    server(HARI_INI({ boleh_masuk: '0', boleh_pulang: '1', presensi: { jam_masuk: '07:42:00', jam_pulang: null } }))
    await mountPage()
    post.mockImplementation(((url: string) =>
      url === '/presensi/pulang'
        ? ok({ tgl: '2026-10-28', jam_masuk: '07:42:00', jam_pulang: '16:05:00', id_lokasi_masuk: '3', jarak_m: '16' })
        : ok({ wajib_geofence: true, dalam_radius: '1', lokasi_terdekat: null })) as never)
    get.mockImplementation(((url: string) =>
      url === '/presensi/saya/hari-ini' ? ok(HARI_INI({ boleh_masuk: '0', boleh_pulang: '1', presensi: { jam_masuk: '07:42:00', jam_pulang: '16:05:00' } })) : ok(RIWAYAT)) as never)

    tombol('presensi-pulang').click()
    await flushPromises()
    expect([pulang(), dialog()]).toEqual([1, null])

    tombol('presensi-pulang').click()
    await flushPromises()
    expect(pulang()).toBe(1)
    expect(dialog()?.textContent).toContain('sudah terekam pukul 16:05')
    await klik('Batal')
    expect([pulang(), dialog()]).toEqual([1, null])

    tombol('presensi-pulang').click()
    await flushPromises()
    await klik('Ya, rekam lagi')
    expect([pulang(), dialog()]).toEqual([2, null])
  })

  it('riwayat: hari, tanggal, jam, badge sumber', async () => {
    server()
    await mountPage()
    const baris = testid('presensi-riwayat-2026-10-27')
    expect(baris?.textContent).toContain('Selasa')
    expect(baris?.textContent).toContain('27 Oktober 2026')
    expect(baris?.textContent).toContain('16:05')
    expect(baris?.textContent).toContain('Manual')
    expect(get).toHaveBeenCalledWith('/presensi/saya', { params: { page: 1, per_page: 20 } })
  })

  it('CR-272: tiga kartu kaca V5; pemilih bulan di header kartu Riwayat; riwayat = daftar di bawah md dan tabel dari md', async () => {
    server()
    await mountPage()
    for (const id of ['presensi-panel-rekam', 'presensi-panel-lokasi', 'presensi-panel-riwayat']) {
      expect(testid(id)?.getAttribute('data-glass')).toBe('true')
    }
    expect(testid('presensi-panel-rekam')?.querySelector('h2')?.textContent).toBe('Presensi Saya')
    expect(testid('presensi-panel-lokasi')?.querySelector('h2')?.textContent).toBe('Status Lokasi')
    const riwayat = testid('presensi-panel-riwayat')
    expect(riwayat?.querySelector('header h2')?.textContent).toBe('Riwayat Presensi')
    expect(riwayat?.querySelector('header [data-testid="presensi-bulan-wadah"]')).not.toBeNull()
    // Judul halaman tetap ada untuk pembaca layar (tanpa judul besar ganda di atas kartu).
    expect(document.body.querySelector('[data-testid="presensi-page"] h1')?.className).toContain('sr-only')

    const daftar = testid('presensi-riwayat-daftar')
    expect(daftar?.className).toContain('md:hidden')
    const item = testid('presensi-riwayat-item-2026-10-27')
    expect(item?.textContent).toContain('Selasa, 27 Oktober 2026')
    expect(item?.textContent).toContain('Jam Pulang 16:05')
    expect(item?.textContent).toContain('Manual')
    const bungkusTabel = testid('presensi-riwayat-tabel')?.parentElement
    expect(bungkusTabel?.className).toContain('hidden')
    expect(bungkusTabel?.className).toContain('md:block')
  })

  it('CR-272 R1: Rekam Masuk navy V5; Rekam Pulang merah saat boleh ditekan dan abu V5 saat tidak boleh (Figma A-01)', async () => {
    server()
    await mountPage()
    expect(tombol('presensi-masuk').className).toContain('bg-v5-primary')
    expect(tombol('presensi-pulang').disabled).toBe(true)
    expect(tombol('presensi-pulang').className).toContain('bg-v5-disabled')
  })

  it('CR-272 R1: sudah presensi masuk dan jendela pulang terbuka → Rekam Masuk abu, Rekam Pulang merah berbentuk pil', async () => {
    server(HARI_INI({ boleh_masuk: '0', boleh_pulang: '1', presensi: { jam_masuk: '07:42:00', jam_pulang: null } }))
    await mountPage()
    expect(tombol('presensi-masuk').className).toContain('bg-v5-disabled')
    expect(tombol('presensi-pulang').disabled).toBe(false)
    expect(tombol('presensi-pulang').className).toContain('bg-danger')
    expect(tombol('presensi-pulang').className).toContain('rounded-full')
  })

  it('CR-272: riwayat gagal dimuat → pesan galat di kartu Riwayat, tanpa tabel dan tanpa "Belum ada data"', async () => {
    pasangGeolokasi()
    get.mockImplementation(((url: string) => (url === '/presensi/saya/hari-ini' ? ok(HARI_INI({ wajib_geofence: '0' })) : gagal(500))) as never)
    post.mockImplementation((() => ok({ wajib_geofence: false, dalam_radius: true, lokasi_terdekat: null })) as never)
    await mountPage()
    expect(testid('presensi-riwayat-galat')).not.toBeNull()
    expect(testid('presensi-riwayat-tabel')).toBeNull()
    expect(testid('presensi-riwayat-kosong')).toBeNull()
  })
})

describe('PresensiPage — memuat tanpa no-data dini (CR-200 R2)', () => {
  it('selama status hari ini & riwayat belum tiba: skeleton kartu-aksi + skeleton tabel; "Belum ada data" baru sesudah respons 0 baris', async () => {
    pasangGeolokasi()
    let hariIniSelesai!: (v: unknown) => void
    let riwayatSelesai!: (v: unknown) => void
    get.mockImplementation(((url: string) =>
      url === '/presensi/saya/hari-ini'
        ? new Promise((r) => (hariIniSelesai = r))
        : url === '/presensi/saya'
          ? new Promise((r) => (riwayatSelesai = r))
          : gagal(404)) as never)
    post.mockImplementation(((url: string) => (url === '/presensi/cek-lokasi' ? ok({ wajib_geofence: false, dalam_radius: true, lokasi_terdekat: null }) : gagal(404))) as never)
    await mountPage()

    expect(testid('presensi-riwayat-kosong')).toBeNull()
    expect(document.body.querySelector('[data-ui="content-skeleton"][data-varian="kartu-aksi"]')).not.toBeNull()
    expect(document.body.querySelector('[data-testid="presensi-panel-riwayat"] [data-ui="table-skeleton"]')).not.toBeNull()

    hariIniSelesai({ data: HARI_INI({ wajib_geofence: '0' }) })
    await flushPromises()
    // Status hari ini sudah ada, riwayat masih ditahan → tetap skeleton tabel, bukan "Belum ada data".
    expect(testid('presensi-riwayat-kosong')).toBeNull()
    expect(document.body.querySelector('[data-testid="presensi-panel-riwayat"] [data-ui="table-skeleton"]')).not.toBeNull()

    riwayatSelesai({ data: { bulan: '2026-10', total: '0', page: '1', per_page: '20', items: [] } })
    await flushPromises()
    expect(testid('presensi-riwayat-kosong')).not.toBeNull()
    expect(document.body.querySelector('[data-testid="presensi-panel-riwayat"] [data-ui="table-skeleton"]')).toBeNull()
  })
})

describe('PresensiPage — CR-323 (audit #12)', () => {
  const hitung = (url: string) => get.mock.calls.filter(([u]) => u === url).length

  it('tab tersembunyi tidak polling "hari ini"; kembali terlihat → disegarkan sekali', async () => {
    server()
    await mountPage()
    expect(hitung('/presensi/saya/hari-ini')).toBe(1)

    const keadaan = vi.spyOn(document, 'visibilityState', 'get').mockReturnValue('hidden')
    await vi.advanceTimersByTimeAsync(3 * 60_000)
    expect(hitung('/presensi/saya/hari-ini')).toBe(1)

    keadaan.mockReturnValue('visible')
    document.dispatchEvent(new Event('visibilitychange'))
    await flushPromises()
    expect(hitung('/presensi/saya/hari-ini')).toBe(2)

    await vi.advanceTimersByTimeAsync(60_000)
    expect(hitung('/presensi/saya/hari-ini')).toBe(3)
    keadaan.mockRestore()
  })

  it('ganti bulan dari halaman 2 → satu request riwayat halaman 1 (dulu dua)', async () => {
    server()
    get.mockImplementation(((url: string) =>
      url === '/presensi/saya/hari-ini' ? ok(HARI_INI()) : url === '/presensi/saya' ? ok({ ...RIWAYAT, total: '60' }) : gagal(404)) as never)
    const wrapper = await mountPage()
    expect(hitung('/presensi/saya')).toBe(1)

    wrapper.findComponent(UiPagination).vm.$emit('update:page', 2)
    await flushPromises()
    expect(hitung('/presensi/saya')).toBe(2)

    get.mockClear()
    wrapper.findComponent(UiMonthPicker).vm.$emit('update:modelValue', '2026-09')
    await flushPromises()
    expect(get.mock.calls.filter(([u]) => u === '/presensi/saya')).toHaveLength(1)
  })
})
