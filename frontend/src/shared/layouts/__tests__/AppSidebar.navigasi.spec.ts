/**
 * CR-206 (permintaan Horii 02-12) di AppSidebar:
 * - item menu yang diklik langsung tersorot selama halaman tujuan dimuat; gagal/batal → kembali ke menu aktif;
 * - prefetch chunk saat hover/fokus item;
 * - prefetch saat idle hanya untuk menu yang diberikan (terlihat sesuai peran), bukan semua rute router.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { FileText } from 'lucide-vue-next'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import AppSidebar from '../AppSidebar.vue'
import type { NavGroup } from '../nav.config'
import { resetPrefetchRute } from '../prefetchRute'
import { resetKeadaanSidebar } from '../sidebarState'

enableAutoUnmount(afterEach)
beforeEach(() => {
  resetKeadaanSidebar()
  resetPrefetchRute()
})
afterEach(() => vi.useRealTimers())

const stub = { render: () => null }

function tahanan() {
  let lepas!: () => void
  let gagal!: (e: Error) => void
  const janji = new Promise<{ default: typeof stub }>((r, j) => {
    lepas = () => r({ default: stub })
    gagal = j
  })
  const pemuat = vi.fn(() => janji)
  return { pemuat, lepas: () => lepas(), gagal: (e: Error) => gagal(e) }
}

const groups: NavGroup[] = [
  {
    key: 'utama',
    title: 'Utama',
    items: [
      { key: 'beranda', label: 'Beranda', icon: FileText, to: '/', phase: 0 },
      { key: 'a', label: 'Menu A', icon: FileText, to: '/a', phase: 0 },
      { key: 'grup', label: 'Grup', icon: FileText, phase: 0, children: [{ key: 'b', label: 'Menu B', to: '/b' }] },
    ],
  },
]

async function pasang(opsi: { idle?: boolean } = {}) {
  const a = tahanan()
  const b = tahanan()
  const rahasia = vi.fn(() => Promise.resolve({ default: stub }))
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: stub },
      { path: '/a', component: a.pemuat },
      { path: '/b', component: b.pemuat },
      // Rute yang ada di router tetapi tidak ada di menu peran ini.
      { path: '/rahasia', component: rahasia },
    ],
  })
  router.onError(() => {})
  await router.push('/')
  if (opsi.idle) vi.useFakeTimers()
  const w = mount(AppSidebar, {
    props: { groups, collapsed: false, mobileOpen: false, userName: 'Uji', userSubtitle: 'Pegawai' },
    global: { plugins: [router] },
    attachTo: document.body,
  })
  if (!opsi.idle) await flushPromises()
  return { w, router, a, b, rahasia }
}

const aktif = (w: Awaited<ReturnType<typeof pasang>>['w']) => w.findAll('[aria-current="page"]').map((x) => x.text().trim())

describe('AppSidebar — sorotan klik instan (CR-206)', () => {
  it('klik "Menu A" langsung tersorot sebelum halaman selesai dimuat; sesudah berhasil mengikuti rute final', async () => {
    const { w, router, a } = await pasang()
    expect(aktif(w)).toEqual(['Beranda'])
    await w.get('[data-testid="nav-a"]').trigger('click', { button: 0 })
    expect(router.currentRoute.value.path).toBe('/')
    expect(aktif(w)).toEqual(['Menu A'])
    a.lepas()
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/a')
    expect(aktif(w)).toEqual(['Menu A'])
  })

  it('navigasi gagal (chunk gagal dimuat) → sorotan kembali ke menu aktif', async () => {
    const { w, router, b } = await pasang()
    await w.get('[data-testid="nav-grup"]').trigger('click')
    await w.get('[data-testid="nav-b"]').trigger('click', { button: 0 })
    expect(aktif(w)).toEqual(['Menu B'])
    b.gagal(new Error('chunk'))
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/')
    expect(aktif(w)).toEqual(['Beranda'])
  })

  it('R1 catatan 1: klik A lalu B beruntun → A yang dibatalkan tidak mengembalikan sorotan; B tetap tersorot sampai selesai', async () => {
    const { w, router, a, b } = await pasang()
    await w.get('[data-testid="nav-grup"]').trigger('click')
    await w.get('[data-testid="nav-a"]').trigger('click', { button: 0 })
    await w.get('[data-testid="nav-b"]').trigger('click', { button: 0 })
    expect(aktif(w)).toEqual(['Menu B'])
    a.lepas()
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/')
    expect(aktif(w)).toEqual(['Menu B'])
    b.lepas()
    await flushPromises()
    expect(router.currentRoute.value.path).toBe('/b')
    expect(aktif(w)).toEqual(['Menu B'])
  })

  it('klik dengan Ctrl (buka tab baru) tidak mengubah sorotan', async () => {
    const { w } = await pasang()
    await w.get('[data-testid="nav-a"]').trigger('click', { button: 0, ctrlKey: true })
    expect(aktif(w)).toEqual(['Beranda'])
  })
})

describe('AppSidebar — prefetch (CR-206)', () => {
  it('hover dan fokus item memanggil pemuat chunk rute tujuan (sekali)', async () => {
    const { w, a, b } = await pasang()
    await w.get('[data-testid="nav-a"]').trigger('mouseenter')
    await w.get('[data-testid="nav-a"]').trigger('focus')
    expect(a.pemuat).toHaveBeenCalledTimes(1)
    await w.get('[data-testid="nav-grup"]').trigger('click')
    await w.get('[data-testid="nav-b"]').trigger('focus')
    expect(b.pemuat).toHaveBeenCalledTimes(1)
  })

  it('idle (sesudah jeda, berurutan): memuat chunk semua menu yang terlihat saja, bukan rute lain di router', async () => {
    Object.defineProperty(navigator, 'connection', { value: { effectiveType: '4g' }, configurable: true })
    const { a, b, rahasia } = await pasang({ idle: true })
    await vi.advanceTimersByTimeAsync(1000)
    expect(a.pemuat).not.toHaveBeenCalled()
    await vi.advanceTimersByTimeAsync(10_000)
    expect(a.pemuat).toHaveBeenCalledTimes(1)
    a.lepas()
    await vi.advanceTimersByTimeAsync(10_000)
    expect(b.pemuat).toHaveBeenCalledTimes(1)
    b.lepas()
    await vi.advanceTimersByTimeAsync(10_000)
    expect(rahasia).not.toHaveBeenCalled()
    Reflect.deleteProperty(navigator, 'connection')
  })

  it('idle dimatikan saat saveData (koneksi 4g) dan saat Network Information API tidak ada', async () => {
    Object.defineProperty(navigator, 'connection', { value: { effectiveType: '4g', saveData: true }, configurable: true })
    try {
      const { a, b } = await pasang({ idle: true })
      await vi.advanceTimersByTimeAsync(10_000)
      expect(a.pemuat).not.toHaveBeenCalled()
      expect(b.pemuat).not.toHaveBeenCalled()
    } finally {
      Reflect.deleteProperty(navigator, 'connection')
    }
  })

  it('tanpa Network Information API: idle tidak jalan, tetapi hover tetap memuat chunk', async () => {
    const { w, a, b } = await pasang({ idle: true })
    await vi.advanceTimersByTimeAsync(20_000)
    expect(a.pemuat).not.toHaveBeenCalled()
    expect(b.pemuat).not.toHaveBeenCalled()
    await w.get('[data-testid="nav-a"]').trigger('mouseenter')
    expect(a.pemuat).toHaveBeenCalledTimes(1)
  })
})
