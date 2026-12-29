/**
 * F-08 Pusat Notifikasi (MAKE-085): klien (amplop dibuka interceptor, normalisasi), composable lonceng singleton
 * (polling, null ≠ 0, galat dipertahankan), tab daftar (tombol ikon Buka/Tandai dibaca/Hapus, Hapus tersembunyi untuk layanan,
 * Buka menandai dibaca lalu membuka halaman sumber), tab per role, dan lonceng topbar (titik merah + klik).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

vi.mock('@/lib/axios', () => ({
  api: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
  isApiError: (v: unknown) => typeof v === 'object' && v !== null && 'isNetworkError' in v && 'original' in v,
}))
vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn().mockResolvedValue(undefined), changePassword: vi.fn() },
}))

import { clickIconAction, iconActions } from '@/shared/components/__tests__/iconActions.helpers'
import { Role, type RoleCode } from '@/features/auth/types'
import { resetHaloSimpeg, setRingkasanHalo } from '@/features/halo-simpeg/stores/haloSimpeg'
import { api } from '@/lib/axios'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'
import { useToast } from '@/shared/ui'

import DaftarNotifikasiTab from '../components/DaftarNotifikasiTab.vue'
import { INTERVAL_POLLING_MS, resetRingkasanNotifikasi, totalRingkasan, useRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { BUTUH_APPROVAL_ROLES, NOTIFIKASI_DAFTAR_ROLES } from '../index'
import { notifikasiService } from '../services/notifikasi.service'
import NotifikasiPage from '../views/NotifikasiPage.vue'

const get = vi.mocked(api.get)
const post = vi.mocked(api.post)
const del = vi.mocked(api.delete)
const stub = { render: () => h('div') }

const RINGKASAN = { notifikasi_belum_dibaca: 2, butuh_approval: 1, akses_approval: true, berita_belum_dibaca: null, tiket_belum_dibaca: null, pengajuan_belum_dibaca: null, diperbarui_at: '2026-11-10T08:00:00Z' }

const ITEM_RIWAYAT = {
  id: 'alamat:5', sumber: 'alamat', judul: 'Riwayat Alamat', keterangan: 'Riwayat Alamat disetujui.', status_label: 'Disetujui',
  reason_note: null, url_fe: '/pegawai/123?tab=alamat', dibaca: false, waktu: '2026-11-02T09:00:00Z', dapat_dihapus: true,
}
const ITEM_LAYANAN = {
  id: 'layanan:9', sumber: 'layanan', judul: 'Pengajuan cuti', keterangan: 'Cuti ditolak', status_label: 'Keputusan',
  reason_note: 'Alasan uji', url_fe: '/layanan/cuti/7', dibaca: true, waktu: '2026-11-01T08:00:00Z', dapat_dihapus: false,
}

function jawab(path: string): unknown {
  if (path === '/notifikasi/ringkasan') return RINGKASAN
  if (path === '/notifikasi') return { items: [ITEM_RIWAYAT, ITEM_LAYANAN], total: 2, belum_dibaca: 1, page: 1, per_page: 20 }
  if (path === '/notifikasi/butuh-approval') return { total: 0, grup: [], riwayat: null }
  if (path === '/notifikasi/histori-approval') return { bulan: '2026-11', pilihan_bulan: ['2026-11', '2026-10'], items: [], total: 0, page: 1, per_page: 20 }
  return {}
}

function routerUji() {
  const router = createShellRouter()
  router.addRoute({ path: '/notifikasi', name: 'notifikasi', component: stub })
  router.addRoute({ path: '/pegawai/:nip/x', component: stub })
  router.addRoute({ path: '/layanan/cuti/:id', component: stub })
  router.addRoute({ path: '/halo-simpeg', name: 'halo-simpeg', component: stub })
  return router
}

beforeEach(() => {
  resetRingkasanNotifikasi()
  get.mockReset().mockImplementation(async (path: string) => ({ data: jawab(path) }) as never)
  post.mockReset().mockResolvedValue({ data: { diubah: 1 } } as never)
  del.mockReset().mockResolvedValue({ data: { dihapus: true } } as never)
})

afterEach(() => {
  vi.useRealTimers()
  resetRingkasanNotifikasi()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('notifikasi.service', () => {
  it('membaca res.data langsung (amplop dibuka interceptor) dan menormalkan null sumber', async () => {
    get.mockResolvedValueOnce({ data: { notifikasi_belum_dibaca: '3', butuh_approval: 0, berita_belum_dibaca: null, diperbarui_at: 'x' } } as never)
    const r = await notifikasiService.ringkasan()
    expect(get).toHaveBeenCalledWith('/notifikasi/ringkasan')
    // `akses_approval` (CR-240) bukan `true` → false (fail-closed).
    expect(r).toEqual({ notifikasi_belum_dibaca: 3, butuh_approval: 0, akses_approval: false, berita_belum_dibaca: null, tiket_belum_dibaca: null, pengajuan_belum_dibaca: null, diperbarui_at: 'x' })
    get.mockResolvedValueOnce({ data: { akses_approval: true } } as never)
    expect((await notifikasiService.ringkasan()).akses_approval).toBe(true)
  })

  it('CR-240: antrean dinormalkan (angka string MySQLi → number, null aman) dan parameter kosong tidak dikirim', async () => {
    get.mockResolvedValueOnce({
      data: {
        items: [{ ref: 'biodata:9', jenis: 'biodata', label_jenis: 'Data Umum', id: '9', nip: '1980', nama: 'Budi', satker: null, id_unit: '3', id_satker: null, keterangan: 'k', status: '0', status_label: 'Menunggu', waktu: null, versi: 'v', milik_sendiri: true, tautan: { fe: null, api_detail: 'a', api_proses: null } }],
        total: '1', page: '1', per_page: '20', jumlah_per_jenis: { biodata: '1' },
        opsi_jenis: [{ kode: 'biodata', label: 'Data Umum' }], opsi_lingkup: [{ tipe: 'unit', id: '3', label: 'Unit', satker: [{ id: '12', label: 'S' }] }],
      },
    } as never)
    const r = await notifikasiService.antrean({ jenis: 'biodata', unit: 3, satker: 12, search: '', page: 2, per_page: 20 })
    expect(get).toHaveBeenCalledWith('/notifikasi/butuh-approval/antrean', { params: { jenis: 'biodata', unit: 3, page: 2, per_page: 20 } })
    expect(r.items[0]).toMatchObject({ id: 9, id_unit: 3, id_satker: null, status: 0, satker: null, milik_sendiri: true, tautan: { fe: null, api_detail: 'a', api_proses: null } })
    expect(r).toMatchObject({ total: 1, page: 1, per_page: 20, jumlah_per_jenis: { biodata: 1 } })
    expect(r.opsi_lingkup).toEqual([{ tipe: 'unit', id: 3, label: 'Unit', satker: [{ id: 12, label: 'S' }] }])
  })

  it('baca/hapus memakai id gabungan sumber:id', async () => {
    await notifikasiService.baca({ ids: ['alamat:5'] })
    expect(post).toHaveBeenCalledWith('/notifikasi/baca', { ids: ['alamat:5'] })
    await notifikasiService.hapus('alamat:5')
    expect(del).toHaveBeenCalledWith('/notifikasi/alamat/5')
  })

  it('ekspor role untuk jalur lain ikut legacy (Q7-29)', () => {
    expect(BUTUH_APPROVAL_ROLES).toEqual([Role.SUPER_ADMIN, Role.PEGAWAI, Role.ADMIN_SATKER])
    expect(NOTIFIKASI_DAFTAR_ROLES).toEqual([Role.PEGAWAI, Role.ADMIN_SATKER, Role.PTT, Role.PPPK])
  })
})

describe('useRingkasanNotifikasi', () => {
  it('total menjumlah angka dengan null = 0', () => {
    expect(totalRingkasan(null)).toBe(0)
    expect(totalRingkasan({ ...RINGKASAN, berita_belum_dibaca: 4 })).toBe(7)
  })

  it('CR-212 R2 (putusan Horii): tiket Halo TIDAK dihitung di angka lonceng/menu Notifikasi', () => {
    expect(totalRingkasan({ ...RINGKASAN, tiket_belum_dibaca: 5 })).toBe(3)
    expect(totalRingkasan({ ...RINGKASAN, notifikasi_belum_dibaca: 0, butuh_approval: 0, tiket_belum_dibaca: 9 })).toBe(0)
  })

  it('satu instance bersama, polling 60 detik, galat mempertahankan nilai terakhir', async () => {
    vi.useFakeTimers()
    const Pemakai = { setup: () => useRingkasanNotifikasi(), render: () => h('div') }
    const a = mount(Pemakai)
    const b = mount(Pemakai)
    await flushPromises()

    expect(get.mock.calls.filter(([p]) => p === '/notifikasi/ringkasan')).toHaveLength(1)
    expect((a.vm as unknown as { total: number }).total).toBe(3)
    expect((b.vm as unknown as { ringkasan: unknown }).ringkasan).toEqual(RINGKASAN)

    get.mockRejectedValueOnce({ isNetworkError: true, original: {}, message: 'x' })
    await vi.advanceTimersByTimeAsync(INTERVAL_POLLING_MS)
    expect(get.mock.calls.filter(([p]) => p === '/notifikasi/ringkasan')).toHaveLength(2)
    expect((a.vm as unknown as { total: number }).total).toBe(3)

    a.unmount()
    b.unmount()
    await vi.advanceTimersByTimeAsync(INTERVAL_POLLING_MS * 2)
    expect(get.mock.calls.filter(([p]) => p === '/notifikasi/ringkasan')).toHaveLength(2)
  })
})

describe('DaftarNotifikasiTab', () => {
  async function mountTab(bolehHapus = true) {
    loginAs(Role.PEGAWAI)
    const router = routerUji()
    await router.push('/notifikasi')
    const wrapper = mount(DaftarNotifikasiTab, { props: { bolehHapus }, global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    return { wrapper, router }
  }

  it('aksi baris tombol ikon (MAKE-099): Hapus hanya untuk riwayat (merah, paling kanan), Tandai dibaca hanya yang belum dibaca', async () => {
    const { wrapper } = await mountTab()
    expect(wrapper.findAll('[data-testid^="notifikasi-row-"]')).toHaveLength(2)

    expect(iconActions(wrapper, 'notifikasi-row-alamat:5')).toEqual([
      { testid: 'notifikasi-buka-alamat-5', label: 'Buka notifikasi Riwayat Alamat', danger: false, disabled: false },
      { testid: 'notifikasi-baca-alamat-5', label: 'Tandai dibaca notifikasi Riwayat Alamat', danger: false, disabled: false },
      { testid: 'notifikasi-hapus-alamat-5', label: 'Hapus notifikasi Riwayat Alamat', danger: true, disabled: false },
    ])
    expect(iconActions(wrapper, 'notifikasi-row-layanan:9').map((a) => a.testid)).toEqual(['notifikasi-buka-layanan-9'])
    expect(wrapper.find('[data-testid^="notifikasi-actions-"]').exists()).toBe(false)
  })

  it('role tanpa hak hapus tidak melihat Hapus', async () => {
    const { wrapper } = await mountTab(false)
    expect(iconActions(wrapper, 'notifikasi-row-alamat:5').map((a) => a.testid)).toEqual(['notifikasi-buka-alamat-5', 'notifikasi-baca-alamat-5'])
  })

  it('Buka menandai dibaca lalu membuka halaman sumber (Q7-31)', async () => {
    const { wrapper, router } = await mountTab()
    const push = vi.spyOn(router, 'push')
    await clickIconAction(wrapper, 'notifikasi-buka-alamat-5')
    await flushPromises()

    expect(post).toHaveBeenCalledWith('/notifikasi/baca', { ids: ['alamat:5'] })
    expect(push).toHaveBeenCalledWith('/pegawai/123?tab=alamat')
  })

  it('Tandai semua dibaca memanggil semua = true', async () => {
    const { wrapper } = await mountTab()
    await wrapper.get('[data-testid="notifikasi-baca-semua"]').trigger('click')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/notifikasi/baca', { semua: true })
  })

  it('CR-212: tombol ikon = <button type="button"> yang bisa difokus Tab dengan aria-label; Hapus membuka ConfirmDialog sebelum API', async () => {
    const { wrapper } = await mountTab()
    for (const id of ['notifikasi-buka-alamat-5', 'notifikasi-baca-alamat-5', 'notifikasi-hapus-alamat-5']) {
      const tombol = wrapper.get(`[data-testid="${id}"]`)
      expect(tombol.element.tagName).toBe('BUTTON')
      expect(tombol.attributes('type')).toBe('button')
      expect(tombol.attributes('tabindex')).not.toBe('-1')
      expect(tombol.attributes('title')).toBeUndefined()
      expect(tombol.attributes('aria-label')).toMatch(/notifikasi Riwayat Alamat$/)
      ;(tombol.element as HTMLButtonElement).focus()
      expect(document.activeElement).toBe(tombol.element)
    }
    await clickIconAction(wrapper, 'notifikasi-hapus-alamat-5')
    await flushPromises()
    const dialog = document.body.querySelector('[role="alertdialog"], [role="dialog"]')
    expect(dialog?.textContent).toContain('Hapus notifikasi?')
    expect(del).not.toHaveBeenCalled()
  })

  const konfirmasiHapus = async (wrapper: Awaited<ReturnType<typeof mountTab>>['wrapper']) => {
    await clickIconAction(wrapper, 'notifikasi-hapus-alamat-5')
    await flushPromises()
    const ya = [...document.body.querySelectorAll<HTMLButtonElement>('[role="alertdialog"] button, [role="dialog"] button')].find((b) => b.textContent?.includes('Ya, hapus'))
    ya?.click()
    await flushPromises()
  }

  it('CR-266: konfirmasi "Ya, hapus" memanggil API (bug: dialog mengosongkan baris sebelum confirm) → toast sukses, dialog tertutup', async () => {
    useToast().clear()
    const { wrapper } = await mountTab()
    await konfirmasiHapus(wrapper)
    expect(del).toHaveBeenCalledTimes(1)
    expect(del.mock.calls[0][0]).toContain('alamat')
    expect(useToast().items.value.map((t) => t.message)).toContain('Notifikasi dihapus.')
    expect(document.body.querySelector('[role="alertdialog"]')).toBeNull()
    expect(wrapper.find('[data-testid="notifikasi-notice"]').exists()).toBe(false)
  })

  it('CR-266: hapus gagal → toast error, dialog tertutup, daftar tetap tampil', async () => {
    useToast().clear()
    del.mockRejectedValue({ status: 500, message: 'Server sibuk.', errors: null, isNetworkError: false, original: new Error('x') })
    const { wrapper } = await mountTab()
    await konfirmasiHapus(wrapper)
    expect(del).toHaveBeenCalledTimes(1)
    const t = useToast().items.value
    expect(t.some((x) => x.type === 'error' && x.message.includes('Server sibuk.'))).toBe(true)
    expect(document.body.querySelector('[role="alertdialog"]')).toBeNull()
    expect(wrapper.find('[data-testid="notifikasi-row-alamat:5"]').exists()).toBe(true)
  })
})

describe('NotifikasiPage — daftar saja (CR-240: tab Approval pindah ke submenu, Q7-29 per role di nav.config)', () => {
  async function pasang(role: RoleCode) {
    loginAs(role)
    const router = routerUji()
    await router.push('/notifikasi')
    const wrapper = mount(NotifikasiPage, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    return wrapper
  }

  it.each([Role.PEGAWAI, Role.ADMIN_SATKER, Role.PTT, Role.PPPK])('role %i: daftar notifikasi tampil tanpa tab Approval', async (role) => {
    const wrapper = await pasang(role)
    // CR-242 (P-7): role 2/6/7 punya tab Notifikasi | History Pengajuan; tidak ada tab Approval. Role 3 tanpa tab.
    const tabs = wrapper.find('[data-testid="notifikasi-tabs"]')
    if (role === Role.ADMIN_SATKER) expect(tabs.exists()).toBe(false)
    else expect(tabs.findAll('[role="tab"]').map((t) => t.text())).toEqual(['Notifikasi', 'History Pengajuan'])
    expect(wrapper.find('[data-testid="notifikasi-butuh-approval"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="notifikasi-histori"]').exists()).toBe(false)
    expect(get).toHaveBeenCalledWith('/notifikasi', expect.anything())
  })
})

describe('NotifikasiPage — entri Tiket Halo Simpeg (H8-15 (b), MAKE-073)', () => {
  async function pasang(role: RoleCode, tiket: number | null) {
    get.mockImplementation(async (path: string) => ({ data: path === '/notifikasi/ringkasan' ? { ...RINGKASAN, tiket_belum_dibaca: tiket } : jawab(path) }) as never)
    loginAs(role)
    const router = routerUji()
    await router.push('/notifikasi')
    const wrapper = mount(NotifikasiPage, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    return { wrapper, router }
  }

  afterEach(() => resetHaloSimpeg())

  it.each([0, null])('tiket_belum_dibaca %s → entri tidak tampil', async (n) => {
    const { wrapper } = await pasang(Role.PEGAWAI, n)
    expect(wrapper.find('[data-testid="notifikasi-entri-tiket"]').exists()).toBe(false)
  })

  it('tampil di atas daftar dengan angka; tanpa ringkasan sisi petugas → /halo-simpeg', async () => {
    const { wrapper, router } = await pasang(Role.PEGAWAI, 3)
    const entri = wrapper.get('[data-testid="notifikasi-entri-tiket"]')
    expect(entri.text()).toBe('Tiket Halo Simpeg (3)')
    // Entri tiket di atas daftar notifikasi.
    expect(entri.element.compareDocumentPosition(wrapper.get('[data-testid="notifikasi-daftar"]').element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    await entri.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/halo-simpeg')
  })

  it('sisi petugas punya angka → tab antrean', async () => {
    setRingkasanHalo({ belum_dibaca_saya: 0, belum_dibaca_petugas: 0, perlu_tindak: 1, badge: 1, total: 0 })
    const { wrapper, router } = await pasang(Role.SUPER_ADMIN, 2)
    await wrapper.get('[data-testid="notifikasi-entri-tiket"]').trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.fullPath).toBe('/halo-simpeg?tab=antrean')
  })
})

// CR-135: test "ACTIVE_PHASE < FASE_LONCENG" dipindah ke loncengNonaktif.spec.ts (ACTIVE_PHASE asli kini 8, di sana dimock 6).

describe('DaftarNotifikasiTab — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  async function mountTanpaTunggu() {
    loginAs(Role.PEGAWAI)
    const router = routerUji()
    await router.push('/notifikasi')
    return mount(DaftarNotifikasiTab, { props: { bolehHapus: true }, global: { plugins: [router] }, attachTo: document.body })
  }

  it('daftar tertunda: bukan teks kosong; sesudah respons kosong: teks kosong tampil', async () => {
    let selesai!: (v: unknown) => void
    get.mockImplementation(((path: string) =>
      path === '/notifikasi' ? new Promise((r) => (selesai = r)) : Promise.resolve({ data: jawab(path) })) as never)
    const w = await mountTanpaTunggu()
    expect(w.find('[data-testid="notifikasi-empty"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="notifikasi-empty"]').exists()).toBe(false)

    selesai({ data: { items: [], total: 0, belum_dibaca: 0, page: 1, per_page: 20 } })
    await flushPromises()
    expect(w.find('[data-testid="notifikasi-empty"]').exists()).toBe(true)
  })

  it('galat muat: tanpa teks kosong', async () => {
    get.mockImplementation((async (path: string) => {
      if (path === '/notifikasi') throw new Error('x')
      return { data: jawab(path) }
    }) as never)
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="notifikasi-notice"]').exists()).toBe(true)
    expect(w.find('[data-testid="notifikasi-empty"]').exists()).toBe(false)

    // CR-355 (T-19): Coba Lagi memuat ulang dan menghapus pesan galat.
    get.mockImplementation((async (path: string) => ({ data: jawab(path) })) as never)
    await w.get('[data-testid="notifikasi-coba-lagi"]').trigger('click')
    await flushPromises()
    expect(w.find('[data-testid="notifikasi-notice"]').exists()).toBe(false)
  })

  it('R1 F-2: muat ULANG gagal sesudah daftar kosong tampil → kosong lama tidak ikut tampil', async () => {
    let gagal = false
    get.mockImplementation((async (path: string) => {
      if (path === '/notifikasi') {
        if (gagal) throw new Error('x')
        return { data: { items: [], total: 0, belum_dibaca: 0, page: 1, per_page: 20 } }
      }
      return { data: jawab(path) }
    }) as never)
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="notifikasi-empty"]').exists()).toBe(true)

    gagal = true
    w.findComponent({ name: 'UiSelect' }).vm.$emit('update:modelValue', 'belum')
    await flushPromises()
    expect(w.find('[data-testid="notifikasi-notice"]').exists()).toBe(true)
    expect(w.find('[data-testid="notifikasi-empty"]').exists()).toBe(false)
  })
})
