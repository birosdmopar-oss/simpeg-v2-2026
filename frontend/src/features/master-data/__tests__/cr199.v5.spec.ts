/**
 * CR-199 (V5, izin #26.6) — Hari Libur, Web Config, Lihat FAQ mengikuti pola Master Data CR-198 / Akun CR-197:
 * kartu kaca + CTA, cari satu baris dengan filter (U6/U8), kolom Aksi sticky (U2), State Message + fokus (K8/U10),
 * paginasi tetap saat memuat (U7), toast (K4), Hapus keep-open; Web Config tetap per grup (termasuk Kop Dokumen PDF);
 * FAQ rating tetap Membantu / Kurang Membantu. Plus catatan review CR-198 (a) dan (b).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

vi.mock('../services/hariLibur.service', () => ({
  hariLiburService: { list: vi.fn(), setStatus: vi.fn(), remove: vi.fn(), jenisOptions: vi.fn(), create: vi.fn(), update: vi.fn() },
}))
vi.mock('../services/webConfig.service', () => ({ webConfigService: { list: vi.fn(), save: vi.fn(), remove: vi.fn(), get: vi.fn() } }))
vi.mock('../services/master.service', () => ({
  masterService: { meta: vi.fn(), list: vi.fn(), options: vi.fn(), remove: vi.fn(), reorder: vi.fn(), setStatus: vi.fn() },
}))
vi.mock('../services/faq.service', () => ({ FAQ_SEARCH_MAX_LENGTH: 100, faqService: { rate: vi.fn() } }))

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role, type RoleCode, type User } from '@/features/auth/types'
import { selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { UiPagination, UiSelect, useToast } from '@/shared/ui'

import FaqRatingWidget from '../components/FaqRatingWidget.vue'
import HariLiburFormDialog from '../components/HariLiburFormDialog.vue'
import type { HariLiburRow } from '../hariLibur.types'
import { faqService } from '../services/faq.service'
import { hariLiburService } from '../services/hariLibur.service'
import { masterService } from '../services/master.service'
import { webConfigService } from '../services/webConfig.service'
import type { MasterMeta } from '../types'
import HariLiburView from '../views/HariLiburView.vue'
import MasterDataView from '../views/MasterDataView.vue'
import WebConfigView from '../views/WebConfigView.vue'
import type { WebConfigItem } from '../webConfig.types'

const libur = (id: number, nama: string, status: HariLiburRow['status'] = '1'): HariLiburRow => ({
  id_libur: id,
  id_jenis_libur: 1,
  jenis_libur: 'Libur Nasional',
  tgl_mulai: '2026-01-01',
  tgl_akhir: '2026-01-01',
  nama_libur: nama,
  keterangan: null,
  status,
})
const daftar = (items: HariLiburRow[], total = items.length) => ({ items, total, page: 1, per_page: 20 })
function apiError(message: string, extra: Partial<{ status: number | null; isNetworkError: boolean }> = {}) {
  return { status: 500, message, errors: null, isNetworkError: false, original: {}, ...extra }
}
const toasts = (): Array<[string, string]> => useToast().items.value.map((t) => [t.type, t.message])

async function pasangHariLibur(role: RoleCode = Role.SUPER_ADMIN) {
  setActivePinia(createPinia())
  useAuthStore().user = { username: 'uji', user_level: role } as User
  const w = mount(HariLiburView, { attachTo: document.body })
  await flushPromises()
  return w
}

beforeEach(() => {
  vi.mocked(hariLiburService.list).mockReset().mockResolvedValue(daftar([libur(1, 'Libur Satu'), libur(2, 'Libur Dua', '2')]))
  vi.mocked(hariLiburService.jenisOptions).mockReset().mockResolvedValue([])
})
afterEach(() => {
  document.body.innerHTML = ''
  useToast().clear()
})
// Hook after berjalan terbalik (stack): pembersihan body didaftarkan dulu agar jalan SETELAH auto-unmount.
enableAutoUnmount(afterEach)

describe('Hari Libur V5', () => {
  it('kartu kaca: h1 + CTA primary (role 1); cari satu baris dengan filter Tahun/Status (U6, min 200 px); Aksi sticky (U2)', async () => {
    const w = await pasangHariLibur()
    const kartu = w.get('[data-glass]')
    expect(kartu.get('h1').text()).toBe('Hari Libur')
    expect(kartu.get('[data-testid="hari-libur-add"]').classes()).toContain('bg-brand-primary')
    const bar = w.get('[data-testid="hari-libur-filters"]')
    expect(bar.classes()).toEqual(expect.arrayContaining(['flex', 'flex-wrap', 'items-end']))
    expect(bar.get('input[data-testid="hari-libur-search"]').element.closest('.min-w-\\[12\\.5rem\\]')).not.toBeNull()
    expect(w.findAllComponents(UiSelect).map((s) => s.props('label'))).toEqual(['Tahun', 'Status'])
    expect(w.get('[data-testid="hari-libur-col-actions"]').classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
  })

  it('R1: kolom skeleton = jumlah kolom tabel (7 admin, 6 hanya baca)', async () => {
    vi.mocked(hariLiburService.list).mockReturnValue(new Promise(() => {}))
    let w = await pasangHariLibur()
    expect(w.getComponent({ name: 'UiTableSkeleton' }).props('cols')).toBe(7)
    w.unmount()
    w = await pasangHariLibur(Role.MENTERI)
    expect(w.getComponent({ name: 'UiTableSkeleton' }).props('cols')).toBe(6)
  })

  it('peran hanya baca: tanpa CTA, tanpa filter Status, tanpa kolom Aksi (seperti main)', async () => {
    const w = await pasangHariLibur(Role.MENTERI)
    expect(w.find('[data-testid="hari-libur-add"]').exists()).toBe(false)
    expect(w.find('[data-testid="hari-libur-col-actions"]').exists()).toBe(false)
    expect(w.findAll('thead th').map((th) => th.text())).not.toContain('Aksi')
  })

  it('state: skeleton; no-data + Tambah (role 1); galat + Coba lagi → fokus h1; offline', async () => {
    vi.mocked(hariLiburService.list).mockReturnValue(new Promise(() => {}))
    let w = await pasangHariLibur()
    expect(w.find('[data-testid="hari-libur-loading"] [aria-busy="true"]').exists()).toBe(true)
    w.unmount()

    vi.mocked(hariLiburService.list).mockResolvedValue(daftar([]))
    w = await pasangHariLibur()
    expect(w.get('[data-testid="hari-libur-empty"] [data-ui="state-message"]').attributes('data-state')).toBe('no-data')
    await w.get('[data-testid="hari-libur-empty-add"]').trigger('click')
    expect(w.getComponent(HariLiburFormDialog).props('open')).toBe(true)
    w.unmount()

    vi.mocked(hariLiburService.list).mockRejectedValueOnce(apiError('Terjadi kesalahan server.')).mockResolvedValue(daftar([libur(1, 'Libur Satu')]))
    w = await pasangHariLibur()
    expect(w.get('[data-testid="hari-libur-error"] [data-ui="state-message"]').attributes('data-state')).toBe('error')
    await w.get('[data-testid="hari-libur-retry"]').trigger('click')
    await flushPromises()
    expect(document.activeElement).toBe(w.get('h1').element)
    w.unmount()

    vi.mocked(hariLiburService.list).mockRejectedValueOnce(apiError('Network Error', { status: null, isNetworkError: true }))
    w = await pasangHariLibur()
    expect(w.get('[data-testid="hari-libur-error"] [data-ui="state-message"]').attributes('data-state')).toBe('offline')
  })

  it('tidak ditemukan + Reset Filter: muat sekali, tahun kembali ke tahun berjalan, fokus ke kotak cari', async () => {
    const w = await pasangHariLibur()
    vi.mocked(hariLiburService.list).mockResolvedValue(daftar([]))
    w.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status')!.vm.$emit('update:modelValue', '10')
    await flushPromises()
    expect(w.get('[data-testid="hari-libur-empty"] [data-ui="state-message"]').attributes('data-state')).toBe('no-result')
    vi.mocked(hariLiburService.list).mockResolvedValue(daftar([libur(1, 'Libur Satu')]))
    const sebelum = vi.mocked(hariLiburService.list).mock.calls.length
    await w.get('[data-testid="hari-libur-reset-filter"]').trigger('click')
    await flushPromises()
    expect(hariLiburService.list).toHaveBeenCalledTimes(sebelum + 1)
    expect(vi.mocked(hariLiburService.list).mock.lastCall?.[0]).toMatchObject({ search: '', status: '', tahun: String(new Date().getFullYear()), page: 1 })
    expect(document.activeElement).toBe(w.get('input[data-testid="hari-libur-search"]').element)
  })

  it('U7: paginasi tetap tampil saat memuat ulang dengan tombol aria-disabled', async () => {
    vi.mocked(hariLiburService.list).mockResolvedValue(daftar([libur(1, 'Libur Satu')], 45))
    const w = await pasangHariLibur()
    vi.mocked(hariLiburService.list).mockReturnValue(new Promise(() => {}))
    w.findAllComponents(UiSelect).find((s) => s.props('label') === 'Status')!.vm.$emit('update:modelValue', '1')
    await flushPromises()
    const pag = w.getComponent(UiPagination)
    expect(pag.props('disabled')).toBe(true)
    expect(pag.findAll('nav button').every((b) => b.attributes('aria-disabled') === 'true')).toBe(true)
  })

  it('K4: toast teks main; galat 409 → toast error; Hapus merah keep-open lalu fokus ke judul bila baris hilang', async () => {
    const w = await pasangHariLibur()
    vi.mocked(hariLiburService.setStatus).mockResolvedValue({ ...libur(1, 'Libur Satu'), status: '2' })
    await selectRowAction(w, 'hari-libur-actions-1', 'deactivate')
    await flushPromises()
    expect(toasts()).toEqual([['success', '"Libur Satu" dinonaktifkan dan tidak lagi dihitung sebagai hari libur.']])
    useToast().clear()
    vi.mocked(hariLiburService.setStatus).mockRejectedValueOnce(apiError('Data hari libur sedang diubah pengguna lain. Coba lagi.', { status: 409 }))
    await selectRowAction(w, 'hari-libur-actions-2', 'activate')
    await flushPromises()
    expect(toasts()).toEqual([['error', 'Data hari libur sedang diubah pengguna lain. Coba lagi.']])

    useToast().clear()
    let selesai: (v: unknown) => void = () => {}
    vi.mocked(hariLiburService.remove).mockReturnValue(new Promise((r) => (selesai = r)) as never)
    await selectRowAction(w, 'hari-libur-actions-1', 'delete')
    expect(document.body.querySelector('[role="alertdialog"]')?.getAttribute('data-tone')).toBe('destructive')
    ;[...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button')].at(-1)!.click()
    await flushPromises()
    expect([...document.body.querySelectorAll('[role="alertdialog"] button')].map((b) => b.textContent?.trim())).toEqual(['Batal', 'Memproses...'])
    vi.mocked(hariLiburService.list).mockResolvedValue(daftar([libur(2, 'Libur Dua', '2')]))
    selesai({ deleted: true })
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    expect(document.body.querySelector('[role="alertdialog"]')).toBeNull()
    expect(toasts()[0]?.[0]).toBe('success')
    expect(document.activeElement).toBe(w.get('h1').element)
  })

  it('K7: form edit berjudul "Ubah Hari Libur"; Tambah → "Tambah Hari Libur"', async () => {
    const w = await pasangHariLibur()
    await selectRowAction(w, 'hari-libur-actions-1', 'edit')
    await flushPromises()
    expect(document.body.querySelector('[data-ui="form-dialog"] h2')?.textContent).toBe('Ubah Hari Libur')
  })
})

const wc = (config_name: string, label: string, group: string, extra: Partial<WebConfigItem> = {}): WebConfigItem =>
  ({
    config_name,
    id_web_config: null,
    config_value: null,
    remark: null,
    updated_at: null,
    updated_by: null,
    is_default: true,
    known: true,
    label,
    group,
    type: 'text',
    description: 'Contoh.',
    default: 'x',
    effective: 'x',
    valid: true,
    ...extra,
  }) as WebConfigItem

describe('Web Config V5', () => {
  const items = [
    wc('nama_instansi', 'Nama Instansi', 'Identitas Instansi'),
    wc('kop_html', 'Kop HTML', 'Kop Dokumen PDF', { type: 'html', effective: '<b>INSTANSI</b>', is_default: false }),
    wc('jam_masuk', 'Jam Masuk', 'Presensi'),
  ]
  beforeEach(() => {
    vi.mocked(webConfigService.list).mockReset().mockResolvedValue(items)
  })

  it('tetap per grup (urutan katalog) termasuk Kop Dokumen PDF; nilai HTML tampil sebagai teks; Aksi sticky; kartu kaca', async () => {
    const w = mount(WebConfigView, { attachTo: document.body })
    await flushPromises()
    expect(w.get('[data-glass] h1').text()).toBe('Konfigurasi Web')
    expect(w.findAll('[data-testid^="web-config-group-"]').map((g) => g.text())).toEqual(['Identitas Instansi', 'Kop Dokumen PDF', 'Presensi'])
    const nilai = w.get('[data-testid="web-config-row-kop_html"] [data-testid="web-config-value"]')
    expect(nilai.text()).toBe('<b>INSTANSI</b>')
    expect(nilai.find('b').exists()).toBe(false)
    expect(w.get('[data-testid="web-config-col-actions"]').classes()).toEqual(expect.arrayContaining(['sticky', 'right-0']))
  })

  it('cari tanpa hasil → no-result + Reset Filter (fokus kotak cari); galat → Coba lagi (fokus h1)', async () => {
    const w = mount(WebConfigView, { attachTo: document.body })
    await flushPromises()
    await w.get('input[data-testid="web-config-search"]').setValue('zzz')
    expect(w.get('[data-testid="web-config-empty"] [data-ui="state-message"]').attributes('data-state')).toBe('no-result')
    await w.get('[data-testid="web-config-reset-filter"]').trigger('click')
    await flushPromises()
    expect(w.findAll('[data-testid^="web-config-group-"]')).toHaveLength(3)
    expect(document.activeElement).toBe(w.get('input[data-testid="web-config-search"]').element)
    w.unmount()

    vi.mocked(webConfigService.list).mockRejectedValueOnce(apiError('Terjadi kesalahan server.'))
    const w2 = mount(WebConfigView, { attachTo: document.body })
    await flushPromises()
    await w2.get('[data-testid="web-config-retry"]').trigger('click')
    await flushPromises()
    expect(document.activeElement).toBe(w2.get('h1').element)
  })
})

describe('Lihat FAQ — rating V5', () => {
  it('tetap Membantu / Kurang Membantu (tombol pill + ikon); sesudah Membantu → ucapan terima kasih inline', async () => {
    vi.mocked(faqService.rate).mockResolvedValue({ rate: 1 } as never)
    const w = mount(FaqRatingWidget, { props: { articleId: '1', rating: { can_rate: true, rated: false, rate: null } } })
    const ya = w.get('[data-testid="faq-rate-yes"]')
    const tidak = w.get('[data-testid="faq-rate-no"]')
    expect([ya.text(), tidak.text()]).toEqual(['Membantu', 'Kurang Membantu'])
    for (const b of [ya, tidak]) {
      expect(b.classes()).toContain('rounded-full')
      expect(b.find('svg[aria-hidden="true"]').exists()).toBe(true)
    }
    await ya.trigger('click')
    await flushPromises()
    expect(faqService.rate).toHaveBeenCalledWith('1', { rate: 1 })
    expect(w.get('[data-testid="faq-rating-done"]').text()).toBe('Terima kasih atas penilaian Anda.')
  })
})

describe('Catatan review CR-198', () => {
  it('(a) berpindah master saat opsi filter induk gagal → daftar tetap dimuat (tidak tertahan di skeleton)', async () => {
    const meta = (key: string, extra: Partial<MasterMeta> = {}): MasterMeta =>
      ({ key, label: key, primary_key: 'kode', id_max_length: 10, id_digits: null, auto_increment: false, name_field: 'nama', name_label: 'Nama', name_max_length: 100, has_order: false, has_status: true, parent: null, fields: [], ...extra }) as MasterMeta
    vi.mocked(masterService.meta).mockResolvedValue([meta('provinsi'), meta('kabupaten-kota', { parent: { field: 'id_provinsi', entity: 'provinsi' } })])
    vi.mocked(masterService.list).mockResolvedValue({ items: [{ kode: '1', nama: 'Satu', status: '1' }], total: 1, page: 1, per_page: 20 })
    vi.mocked(masterService.options).mockRejectedValue(new Error('opsi gagal'))
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/master/:entity?', name: 'master-data', component: MasterDataView }] })
    await router.push('/master/kabupaten-kota')
    await router.isReady()
    const w = mount(MasterDataView, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    expect(w.find('[data-testid="master-loading"]').exists()).toBe(false)
    expect(w.findAll('tbody tr')).toHaveLength(1)
  })

  it('(b) UiPagination: panah ke halaman batas (jadi disabled) → fokus pindah ke tombol halaman aktif', async () => {
    const w = mount(UiPagination, { props: { page: 2, perPage: 10, total: 30 }, attachTo: document.body })
    const berikut = w.get('button[aria-label="Halaman berikutnya"]')
    ;(berikut.element as HTMLButtonElement).focus()
    await berikut.trigger('click')
    expect(w.emitted('update:page')).toEqual([[3]])
    await w.setProps({ page: 3 })
    await flushPromises()
    expect((berikut.element as HTMLButtonElement).disabled).toBe(true)
    expect(document.activeElement?.getAttribute('aria-current')).toBe('page')
    expect(document.activeElement?.textContent?.trim()).toBe('3')
  })

  it('(b) kasus negatif: perubahan page dari luar (bukan dari panah) tidak memindah fokus', async () => {
    const luar = document.createElement('button')
    document.body.appendChild(luar)
    luar.focus()
    const w = mount(UiPagination, { props: { page: 2, perPage: 10, total: 30 }, attachTo: document.body })
    await w.setProps({ page: 3 })
    await flushPromises()
    expect(document.activeElement).toBe(luar)
    // Klik angka halaman (bukan panah) ke halaman batas juga tidak memindah fokus.
    const satu = w.findAll('nav button').find((b) => b.text() === '1')!
    ;(satu.element as HTMLButtonElement).focus()
    await satu.trigger('click')
    await w.setProps({ page: 1 })
    await flushPromises()
    expect(document.activeElement).toBe(satu.element)
    luar.remove()
  })
})
