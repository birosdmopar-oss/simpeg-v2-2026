/**
 * SlipGajiPage (D-11, AC-FE.3): empat keadaan legacy [K `list.php`], modal konfirmasi sekali buka (Lanjutkan aktif
 * setelah centang), rincian + Cetak PDF hanya pada sesi buka, keadaan "sudah dibuka" tanpa nominal & tanpa Cetak PDF,
 * 422 saat buka menyegarkan status dari server. Payload memakai angka string (MySQLi).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'status' in v && 'original' in v,
}))
vi.mock('@/features/kepegawaian/services/berkasUnduhan', () => ({ ambilBerkas: vi.fn(), simpanBerkas: vi.fn() }))

import { Role } from '@/features/auth/types'
import { ambilBerkas, simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { api } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { useToast } from '@/shared/ui'

import SlipGajiPage from '../views/SlipGajiPage.vue'

const get = vi.mocked(api.get)
const post = vi.mocked(api.post)
const stub = { render: () => h('div') }

type Item = { periode: string; label: string; ada_data: unknown; dibuka: unknown; viewed_at: string | null; viewed_at_wib: string | null }

const ITEM = (o: Partial<Item> = {}): Item => ({
  periode: '2026-09',
  label: 'September 2026',
  ada_data: true,
  dibuka: false,
  viewed_at: null,
  viewed_at_wib: null,
  ...o,
})

const BUKA = {
  periode: '2026-09',
  label: 'September 2026',
  viewed_at: '2026-10-27T02:00:00Z',
  viewed_at_wib: '27 Oktober 2026, 09:00 WIB',
  rincian: { gjpokok: '3000000.00', tjistri: '300000.00', potpfkbul: '100000.00', bersih_gpp: '3200000.00', kotor: '2000000.00', bersih_tk: '1900000.00', pajak: '70000.00', tunj_pajak: '90000.00', bersih_2: '1850000.00' },
  ringkasan: {
    jumlah_penghasilan_gpp: '3300000.00',
    jumlah_potongan_gpp: '100000.00',
    bersih_gpp: '3200000.00',
    bersih_tk: '1900000.00',
    bersih_2: '1850000.00',
    uang_makan: '0.00',
    total_penghasilan: '5100000.00',
  },
  uang_makan: { nominal: '0.00', hari: null, periode_kehadiran: null, tersedia: false },
  pegawai: { nip: '199001012020011001', nama: 'Dr. Budi Santoso, M.Si.', pangkat: 'Penata / III/c', jabatan: 'Analis Uji', unit: 'Biro Uji', satker: 'Satker Uji' },
}

const toastTeks = () => useToast().items.value.map((t) => `${t.type}|${t.message}`)
const ok = <T>(data: T) => Promise.resolve({ data, headers: {} })
const gagal = (status: number, message = 'x') => Promise.reject({ status, message, errors: null, isNetworkError: false, original: {} })

function daftar(items: Item[], terbaru: string | null = items[0]?.periode ?? null): void {
  get.mockImplementation((url: string) => (url === '/slip-gaji/saya' ? ok({ items, periode_terbaru: terbaru }) : gagal(404)) as never)
}

async function mountPage() {
  loginAs(Role.PEGAWAI)
  const router = createShellRouter()
  router.addRoute({ path: '/presensi/slip-gaji', name: 'presensi-slip-gaji', component: stub })
  await router.push('/presensi/slip-gaji')
  await router.isReady()
  const wrapper = mount(SlipGajiPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return wrapper
}

const $ = (sel: string) => document.body.querySelector(sel)
const testid = (id: string) => $(`[data-testid="${id}"]`)

beforeEach(() => {
  useToast().clear()
  get.mockReset()
  post.mockReset()
})
afterEach(() => {
  document.body.innerHTML = ''
  vi.mocked(ambilBerkas).mockReset()
  vi.mocked(simpanBerkas).mockReset()
})
enableAutoUnmount(afterEach)

describe('SlipGajiPage — keadaan legacy', () => {
  it('tanpa periode: pesan "Tidak ada periode…", tanpa pemilih bulan', async () => {
    daftar([], null)
    await mountPage()
    expect(testid('slip-kosong')?.textContent).toContain('Tidak ada periode slip gaji yang tersedia saat ini.')
    expect(testid('slip-periode')).toBeNull()
  })

  it('data belum tersedia (ada_data "0" string)', async () => {
    daftar([ITEM({ ada_data: '0' })])
    await mountPage()
    expect(testid('slip-belum-tersedia')?.textContent).toContain('Data Belum Tersedia')
    expect(testid('slip-lihat')).toBeNull()
  })

  it('sudah dibuka (kunjungan berikutnya): waktu WIB dari server, tanpa nominal, tanpa Cetak PDF', async () => {
    daftar([ITEM({ dibuka: '1', viewed_at: '2026-10-04T03:00:00Z', viewed_at_wib: '4 Oktober 2026, 10:00 WIB' })])
    await mountPage()
    expect(testid('slip-sudah-dibuka')?.textContent).toContain('Slip Gaji Sudah Dibuka')
    expect(testid('slip-waktu-dibuka')?.textContent).toContain('4 Oktober 2026, 10:00 WIB')
    expect(testid('slip-cetak-pdf')).toBeNull()
    expect(testid('slip-kartu')).toBeNull()
    expect(document.body.textContent).not.toContain('Rp.')
    expect(post).not.toHaveBeenCalled()
  })

  it('periode bawaan = periode_terbaru dari server', async () => {
    daftar([ITEM({ periode: '2026-08', label: 'Agustus 2026' }), ITEM({ periode: '2026-09', label: 'September 2026', ada_data: false })], '2026-09')
    await mountPage()
    expect(testid('slip-belum-tersedia')?.textContent).toContain('September 2026')
  })
})

describe('SlipGajiPage — buka sekali & cetak', () => {
  it.each(['batal', 'esc'] as const)('CR-295 lanjutan: sesudah mencentang persetujuan, %s langsung menutup tanpa konfirmasi "Tutup formulir?"', async (tutup) => {
    daftar([ITEM()])
    await mountPage()
    ;(testid('slip-lihat') as HTMLButtonElement).click()
    await flushPromises()
    ;($('[data-testid="buka-slip-setuju"] input[type="checkbox"]') as HTMLInputElement).click()
    await flushPromises()
    const dialog = testid('buka-slip-dialog') as HTMLElement
    if (tutup === 'batal') [...dialog.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.trim() === 'Batal')!.click()
    else dialog.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(document.querySelector('[role="alertdialog"]')).toBeNull()
    expect(testid('buka-slip-dialog')).toBeNull()
    expect(post).not.toHaveBeenCalled()
  })

  it('Lihat Slip Gaji → modal; Lanjutkan nonaktif sampai centang; buka → kartu + total + Cetak PDF', async () => {
    daftar([ITEM()])
    post.mockImplementation(() => ok(BUKA) as never)
    await mountPage()

    expect(testid('slip-cetak-pdf')).toBeNull()
    ;(testid('slip-lihat') as HTMLButtonElement).click()
    await flushPromises()

    expect(testid('buka-slip-dialog')?.textContent).toContain('Slip gaji hanya dapat dibuka satu kali')
    const lanjut = testid('buka-slip-lanjutkan') as HTMLButtonElement
    expect(lanjut.disabled).toBe(true)

    const centang = $('[data-testid="buka-slip-setuju"] input[type="checkbox"]') as HTMLInputElement
    centang.click()
    await flushPromises()
    expect(lanjut.disabled).toBe(false)

    lanjut.click()
    await flushPromises()

    expect(post).toHaveBeenCalledWith('/slip-gaji/saya/2026-09/buka')
    expect(testid('buka-slip-dialog')).toBeNull()
    expect(testid('slip-identitas')?.textContent).toContain('Dr. Budi Santoso, M.Si.')
    expect(testid('slip-gjpokok')?.textContent).toContain('3.000.000')
    expect(testid('slip-potpfkbul')?.textContent).toContain('- 100.000')
    expect(testid('slip-total')?.textContent).toContain('5.100.000')
    expect(testid('slip-ringkasan')?.textContent).toContain('Total Penghasilan September 2026')
    // CR-067 [K `_slip_content.php` @0cf7e67 :43-46]: bagian TK tanpa baris Pajak / Tunjangan Pajak.
    const tk = $('section[aria-labelledby="slip-tk"]')?.textContent ?? ''
    expect(tk).toContain('Penghasilan Kotor')
    expect(tk).not.toMatch(/Pajak|70\.000|90\.000/)

    vi.mocked(ambilBerkas).mockResolvedValue({ blob: new Blob(['%PDF-']), nama: 'slip.pdf' })
    ;(testid('slip-cetak-pdf') as HTMLButtonElement).click()
    await flushPromises()
    expect(ambilBerkas).toHaveBeenCalledWith('/slip-gaji/saya/2026-09/pdf', 'slip_gaji_2026-09')
    expect(simpanBerkas).toHaveBeenCalledWith({ blob: expect.any(Blob), nama: 'slip.pdf' })
    // CR-285: hasil cetak lewat toast (pola CR-266 / CR-283).
    expect(toastTeks()).toEqual(['success|Berkas slip.pdf diunduh.'])

    // Cetak gagal → toast error berpesan server; tanpa notice lama; slip tetap tampil dan galat-muat tidak muncul.
    useToast().clear()
    vi.mocked(simpanBerkas).mockClear()
    vi.mocked(ambilBerkas).mockRejectedValue({ status: 422, message: 'Slip gaji periode September 2026 belum tersedia.', errors: null, isNetworkError: false, original: {} })
    ;(testid('slip-cetak-pdf') as HTMLButtonElement).click()
    await flushPromises()
    expect(toastTeks()).toEqual(['error|Slip gaji periode September 2026 belum tersedia.'])
    expect(simpanBerkas).not.toHaveBeenCalled()
    expect(testid('slip-cetak-error')).toBeNull()
    expect(testid('slip-failure')).toBeNull()
    expect(testid('slip-kartu')).not.toBeNull()
  })

  it('nominal tidak disimpan di storage browser', async () => {
    daftar([ITEM()])
    post.mockImplementation(() => ok(BUKA) as never)
    const setItem = vi.spyOn(Storage.prototype, 'setItem')
    await mountPage()
    ;(testid('slip-lihat') as HTMLButtonElement).click()
    await flushPromises()
    ;($('[data-testid="buka-slip-setuju"] input[type="checkbox"]') as HTMLInputElement).click()
    await flushPromises()
    ;(testid('buka-slip-lanjutkan') as HTMLButtonElement).click()
    await flushPromises()
    for (const [, nilai] of setItem.mock.calls) expect(String(nilai)).not.toContain('5100000')
    setItem.mockRestore()
  })

  it('422 saat buka (mis. sudah dibuka di perangkat lain): modal ditutup, pesan server tampil, status disegarkan', async () => {
    let panggil = 0
    get.mockImplementation((url: string) => {
      // Shell memanggil pengingat cuti (PRD Fase 4 §6.4.7); hanya daftar slip yang dihitung.
      if (url !== '/slip-gaji/saya') return gagal(404) as never
      panggil += 1
      const dibuka = panggil > 1
      return ok({ items: [ITEM({ dibuka, viewed_at_wib: dibuka ? '27 Oktober 2026, 08:00 WIB' : null })], periode_terbaru: '2026-09' }) as never
    })
    post.mockImplementation(() => gagal(422, 'Slip gaji periode September 2026 sudah dibuka.') as never)
    await mountPage()

    ;(testid('slip-lihat') as HTMLButtonElement).click()
    await flushPromises()
    ;($('[data-testid="buka-slip-setuju"] input[type="checkbox"]') as HTMLInputElement).click()
    await flushPromises()
    ;(testid('buka-slip-lanjutkan') as HTMLButtonElement).click()
    await flushPromises()

    expect(testid('buka-slip-dialog')).toBeNull()
    // CR-285: modal sudah ditutup → pesan lewat toast; `failure` (galat muat) tidak dipakai, keadaan halaman dari server.
    expect(toastTeks()).toEqual(['error|Slip gaji periode September 2026 sudah dibuka.'])
    expect(testid('slip-failure')).toBeNull()
    expect(testid('slip-sudah-dibuka')?.textContent).toContain('27 Oktober 2026, 08:00 WIB')
  })

  it('galat jaringan saat buka tetap di modal dengan pesan baku', async () => {
    daftar([ITEM()])
    post.mockImplementation(() => Promise.reject({ status: null, message: 'x', errors: null, isNetworkError: true, original: {} }) as never)
    await mountPage()
    ;(testid('slip-lihat') as HTMLButtonElement).click()
    await flushPromises()
    ;($('[data-testid="buka-slip-setuju"] input[type="checkbox"]') as HTMLInputElement).click()
    await flushPromises()
    ;(testid('buka-slip-lanjutkan') as HTMLButtonElement).click()
    await flushPromises()
    expect(testid('buka-slip-error')?.textContent).toContain('Tidak dapat terhubung ke server')
    // CR-285: galat di dalam dialog yang masih terbuka tetap inline, tidak dobel sebagai toast.
    expect(toastTeks()).toEqual([])
    expect(testid('buka-slip-dialog')).not.toBeNull()
    expect(testid('slip-kartu')).toBeNull()

    // CR-363: dialog ditutup lalu dibuka lagi → galat percobaan sebelumnya hilang.
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(testid('buka-slip-dialog')).toBeNull()
    ;(testid('slip-lihat') as HTMLButtonElement).click()
    await flushPromises()
    expect(testid('buka-slip-dialog')).not.toBeNull()
    expect(testid('buka-slip-error')).toBeNull()
  })

  it('403 saat memuat daftar → pesan "tidak berhak"', async () => {
    get.mockImplementation(() => gagal(403) as never)
    await mountPage()
    expect(testid('slip-failure')?.textContent).toContain('Anda tidak berhak')
  })

  it('CR-274: kartu kaca "Slip Gaji" dengan notice V5 berjudul; keadaan tersedia di dalam kartu; tanpa Cetak PDF sebelum dibuka', async () => {
    daftar([ITEM()])
    await mountPage()
    const panel = testid('slip-panel')
    expect(panel?.getAttribute('data-glass')).toBe('true')
    expect(panel?.querySelector('header h2')?.textContent).toBe('Slip Gaji')
    expect(document.body.querySelector('[data-testid="slip-gaji-page"] h1')?.className).toContain('sr-only')
    const notice = Array.from(panel?.querySelectorAll('[data-appearance="v5"]') ?? []).map((n) => n.textContent ?? '')
    expect(notice.some((t) => t.includes('Informasi Slip Gaji.') && t.includes('Biro Perencanaan Keuangan'))).toBe(true)
    expect(notice.some((t) => t.includes('Perhatian.') && t.includes('1x per bulan'))).toBe(true)
    expect(panel?.querySelector('[data-testid="slip-tersedia"]')?.textContent).toContain('Data Slip Gaji Tersedia')
    expect(panel?.querySelector('[data-testid="slip-periode"]')).not.toBeNull()
    expect(testid('slip-cetak-pdf')).toBeNull()
  })

  it('CR-274: sesudah dibuka, Cetak PDF berada di header kartu dan rincian di dalam kartu', async () => {
    daftar([ITEM()])
    post.mockImplementation(((url: string) => (url === '/slip-gaji/saya/2026-09/buka' ? ok(BUKA) : gagal(404))) as never)
    await mountPage()
    document.body.querySelector<HTMLElement>('[data-testid="slip-lihat"]')?.click()
    await flushPromises()
    expect(testid('buka-slip-dialog')?.className).toContain('rounded-v5-xl')
    testid('buka-slip-setuju')?.querySelector<HTMLInputElement>('input')?.click()
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-testid="buka-slip-lanjutkan"]')?.click()
    await flushPromises()
    const panel = testid('slip-panel')
    expect(panel?.querySelector('header [data-testid="slip-cetak-pdf"]')).not.toBeNull()
    expect(panel?.querySelector('[data-testid="slip-kartu"]')).not.toBeNull()
  })

  it('CR-274: tanpa periode → keadaan kosong lewat UiStateMessage', async () => {
    daftar([])
    await mountPage()
    expect(testid('slip-kosong')?.querySelector('[data-ui="state-message"]')?.textContent).toContain('Tidak ada periode slip gaji yang tersedia saat ini.')
  })

  it('CR-280: ikon keadaan mengikuti Figma B-01 — dokumen (tersedia), kaca pembesar (belum tersedia), pindai (sudah dibuka)', async () => {
    daftar([ITEM()])
    const w1 = await mountPage()
    expect(testid('slip-tersedia')?.querySelector('svg.lucide-file-text')).not.toBeNull()
    w1.unmount()

    daftar([ITEM({ ada_data: false })])
    const w2 = await mountPage()
    expect(testid('slip-belum-tersedia')?.querySelector('svg.lucide-search')).not.toBeNull()
    w2.unmount()

    daftar([ITEM({ dibuka: true, viewed_at: '2026-10-04T03:00:00Z', viewed_at_wib: '4 Oktober 2026, 10:00 WIB' })])
    await mountPage()
    expect(testid('slip-sudah-dibuka')?.querySelector('svg.lucide-scan-face')).not.toBeNull()
  })
})
