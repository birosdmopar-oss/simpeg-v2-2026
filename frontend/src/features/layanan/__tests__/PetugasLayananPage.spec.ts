/**
 * Paket 9 (MAKE-026) — PetugasLayananPage: ⋮ baris memakai `aksi {}` server (Edit, Aktifkan/Nonaktifkan, Hapus; AGENTS §1,
 * dipilih lewat `data-action`), Hapus lewat ConfirmDialog memanggil service, tombol Tambah mengikuti `can_create`, dan route
 * hanya untuk role 1. Service di-mock; bentuk amplop diuji di petugasLayanan.amplop.spec.ts.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/petugasLayanan.service', () => ({
  petugasLayananService: { jenis: vi.fn(), list: vi.fn(), kandidat: vi.fn(), tambah: vi.fn(), ubah: vi.fn(), hapus: vi.fn() },
}))

import { Role } from '@/features/auth/types'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { useToast } from '@/shared/ui'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

import { LAYANAN_ROUTE, layananRoutes } from '../routes.layanan'
import { petugasLayananService, type PetugasLayanan } from '../services/petugasLayanan.service'
import PetugasLayananPage from '../views/PetugasLayananPage.vue'

const svc = vi.mocked(petugasLayananService)
const GALAT_API = (status: number) => ({ status, message: 'x', errors: null, isNetworkError: false, original: {} })
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const pic = (id: number, status: number, aksi: Partial<PetugasLayanan['aksi']> = {}): PetugasLayanan => ({
  id,
  id_jenis_layanan: 3,
  jenis_layanan: 'Tugas Belajar',
  nip: '198001012005011001',
  nama: 'Budi Santoso',
  jabatan: 'Kepala Bagian',
  satker: 'Satker A',
  unit: 'Biro SDM',
  status,
  label_status: status === 1 ? 'Aktif' : 'Tidak Aktif',
  aksi: { ubah: true, aktifkan: status !== 1, nonaktifkan: status === 1, hapus: true, ...aksi },
})

async function mountHalaman(items: PetugasLayanan[], canCreate = true) {
  loginAs(Role.SUPER_ADMIN as never)
  svc.jenis.mockResolvedValue([{ id_jenis_layanan: 3, jenis_layanan: 'Tugas Belajar', module_name: 'tb' }])
  svc.list.mockResolvedValue({ items, total: items.length, page: 1, per_page: 20, can_create: canCreate })
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/petugas', name: 'layanan-petugas', component: PetugasLayananPage })
  router.addRoute({ path: '/layanan/cuti', name: 'layanan-cuti', component: { render: () => null } })
  await router.push('/layanan/petugas')
  await router.isReady()
  const wrapper = mount(PetugasLayananPage, { global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return { wrapper }
}

afterEach(() => {
  document.body.innerHTML = ''
  window.sessionStorage.clear()
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  useToast().clear()
  for (const fn of Object.values(svc)) (fn as ReturnType<typeof vi.fn>).mockReset()
})

describe('PetugasLayananPage', () => {
  it('filter memiliki label tampak yang terhubung ke kontrol', async () => {
    const { wrapper } = await mountHalaman([])
    for (const [id, teks] of [['jenis', 'Filter jenis layanan'], ['status', 'Filter status']]) {
      const filter = wrapper.get(`[data-testid="layanan-petugas-filter-${id}"]`)
      const label = filter.get('label')
      expect(label.text()).toBe(teks)
      expect(filter.get('[data-testid="ui-select-trigger"]').attributes('aria-labelledby')?.split(' ')).toContain(label.attributes('id'))
    }
  })

  it('Tambah PIC membuka UiFormDialog tanpa Status dan Esc menutupnya', async () => {
    const { wrapper } = await mountHalaman([])
    await wrapper.get('[data-testid="layanan-petugas-tambah"]').trigger('click')
    await flushPromises()
    const dialog = q('[role="dialog"][data-ui="form-dialog"][data-testid="layanan-petugas-form-dialog"]')
    expect(dialog?.textContent).toContain('Tambah PIC Layanan')
    expect(dialog?.querySelector('[data-testid="layanan-petugas-status"]')).toBeNull()
    dialog!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(q('[role="dialog"]')).toBeNull()
  })

  it('⋮ aktif: Edit, Nonaktifkan, Hapus (Aktifkan disembunyikan) — dari aksi server', async () => {
    const { wrapper } = await mountHalaman([pic(7, 1)])
    const menu = await rowMenuActions(wrapper, 'layanan-petugas-actions-7')
    expect(menu.map((m) => m.key)).toEqual(['edit', 'nonaktifkan', 'hapus'])
    expect(menu.find((m) => m.key === 'hapus')?.danger).toBe(true)
  })

  it('⋮ nonaktif: Edit, Aktifkan, Hapus', async () => {
    const { wrapper } = await mountHalaman([pic(8, 0)])
    const menu = await rowMenuActions(wrapper, 'layanan-petugas-actions-8')
    expect(menu.map((m) => m.key)).toEqual(['edit', 'aktifkan', 'hapus'])
  })

  it('Nonaktifkan memanggil ubah dengan status 0 lalu memuat ulang', async () => {
    const { wrapper } = await mountHalaman([pic(7, 1)])
    svc.ubah.mockResolvedValue(undefined)
    await selectRowAction(wrapper, 'layanan-petugas-actions-7', 'nonaktifkan')
    await flushPromises()
    expect(svc.ubah).toHaveBeenCalledWith(7, { status: 0 })
  })

  it('Hapus lewat konfirmasi memanggil service', async () => {
    const { wrapper } = await mountHalaman([pic(7, 1)])
    svc.hapus.mockResolvedValue(undefined)
    await selectRowAction(wrapper, 'layanan-petugas-actions-7', 'hapus')
    await flushPromises()
    expect(svc.hapus).not.toHaveBeenCalled()
    const ya = [...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))
    ya?.click()
    await flushPromises()
    expect(svc.hapus).toHaveBeenCalledWith(7)
  })

  it('CR-266: Nonaktifkan sukses → toast success persis; tanpa galat-muat', async () => {
    const { wrapper } = await mountHalaman([pic(7, 1)])
    svc.ubah.mockResolvedValue(undefined)
    await selectRowAction(wrapper, 'layanan-petugas-actions-7', 'nonaktifkan')
    await flushPromises()
    expect(useToast().items.value.filter((t) => t.type === 'success').map((t) => t.message)).toEqual(['PIC Budi Santoso dinonaktifkan.'])
    expect(q('[data-testid="layanan-petugas-failure"]')).toBeNull()
  })

  it('CR-266: ubah status gagal → toast error; tabel tetap tampil, bukan state galat', async () => {
    const { wrapper } = await mountHalaman([pic(7, 1)])
    svc.ubah.mockRejectedValue(GALAT_API(500))
    await selectRowAction(wrapper, 'layanan-petugas-actions-7', 'nonaktifkan')
    await flushPromises()
    const toasts = useToast().items.value
    expect(toasts.some((t) => t.type === 'error' && t.message.length > 0)).toBe(true)
    expect(toasts.some((t) => t.type === 'success')).toBe(false)
    expect(q('[data-testid="layanan-petugas-failure"]')).toBeNull()
    expect(q('[data-testid="layanan-petugas-baris-7"]')).not.toBeNull()
  })

  it('CR-266: Hapus sukses → toast success; Hapus gagal → toast error, tabel tetap', async () => {
    const klikYa = async () => {
      const ya = [...document.body.querySelectorAll<HTMLButtonElement>('button')].find((b) => b.textContent?.includes('Ya, hapus'))
      ya?.click()
      await flushPromises()
    }
    const { wrapper } = await mountHalaman([pic(7, 1)])
    svc.hapus.mockResolvedValueOnce(undefined)
    await selectRowAction(wrapper, 'layanan-petugas-actions-7', 'hapus')
    await flushPromises()
    await klikYa()
    expect(useToast().items.value.filter((t) => t.type === 'success').map((t) => t.message)).toEqual(['PIC Budi Santoso dihapus.'])

    useToast().clear()
    svc.hapus.mockRejectedValueOnce(GALAT_API(403))
    await selectRowAction(wrapper, 'layanan-petugas-actions-7', 'hapus')
    await flushPromises()
    await klikYa()
    expect(useToast().items.value.some((t) => t.type === 'error' && t.message.length > 0)).toBe(true)
    expect(q('[data-testid="layanan-petugas-failure"]')).toBeNull()
    expect(q('[data-testid="layanan-petugas-baris-7"]')).not.toBeNull()
  })

  it('tombol Tambah PIC hanya bila can_create', async () => {
    const { wrapper } = await mountHalaman([pic(7, 1)], false)
    expect(wrapper.find('[data-testid="layanan-petugas-tambah"]').exists()).toBe(false)
    expect(q('[data-testid="layanan-petugas-tabel"]')).not.toBeNull()
  })
})

describe('route PIC Layanan', () => {
  it('hanya role 1 (Super Admin) yang diizinkan', () => {
    const r = layananRoutes.find((x) => x.name === LAYANAN_ROUTE.PETUGAS)
    expect(r?.meta?.roles).toEqual([Role.SUPER_ADMIN])
  })
})

describe('PetugasLayananPage — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  type ListRes = Awaited<ReturnType<typeof petugasLayananService.list>>

  async function mountTanpaTunggu() {
    loginAs(Role.SUPER_ADMIN as never)
    const router = createShellRouter()
    router.addRoute({ path: '/layanan/petugas', name: 'layanan-petugas', component: PetugasLayananPage })
    await router.push('/layanan/petugas')
    await router.isReady()
    return mount(PetugasLayananPage, { global: { plugins: [router] }, attachTo: document.body })
  }

  it('render pertama dan selama jenis/daftar tertunda: bukan teks kosong; daftar tidak menunggu jenis', async () => {
    let selesai!: (v: ListRes) => void
    svc.jenis.mockReturnValue(new Promise(() => {}))
    svc.list.mockReturnValue(new Promise((r) => (selesai = r)))
    const w = await mountTanpaTunggu()

    expect(w.find('[data-testid="layanan-petugas-kosong"]').exists()).toBe(false)
    await flushPromises()
    expect(svc.list).toHaveBeenCalled()
    expect(w.find('[data-testid="layanan-petugas-kosong"]').exists()).toBe(false)

    selesai({ items: [], total: 0, page: 1, per_page: 20, can_create: true } as ListRes)
    await flushPromises()
    expect(w.find('[data-testid="layanan-petugas-kosong"]').exists()).toBe(true)
  })

  it('galat muat: hanya pesan galat, tanpa teks kosong', async () => {
    svc.jenis.mockResolvedValue([])
    svc.list.mockRejectedValue(new Error('x'))
    const w = await mountTanpaTunggu()
    await flushPromises()
    expect(w.find('[data-testid="layanan-petugas-failure"]').exists()).toBe(true)
    expect(w.find('[data-testid="layanan-petugas-kosong"]').exists()).toBe(false)
  })
})
