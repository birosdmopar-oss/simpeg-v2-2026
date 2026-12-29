/**
 * CR-206 (permintaan Horii 02-12): logout tanpa celah tampilan. Selama keluar (API logout dan halaman login masih
 * dimuat) sidebar TIDAK PERNAH merender menu tanpa peran: setiap perubahan prop `groups` (watch sinkron) dan setiap
 * mutasi DOM daftar menu dipantau, bukan hanya keadaan akhir. Juga jalur sesi habis (clearSession langsung).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { watch } from 'vue'

vi.mock('@/lib/axios', async (asli) => {
  const a = await asli<typeof import('@/lib/axios')>()
  const { adapterPenolakShell } = await import('./shellJaringan')
  return { ...a, api: a.createApiClient({ adapter: adapterPenolakShell }) }
})
vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn().mockResolvedValue(undefined), changePassword: vi.fn() },
}))

import { authService } from '@/features/auth/services/auth.service'
import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'

import { useToast } from '@/shared/ui'

import AppSidebar from '../AppSidebar.vue'
import type { NavGroup } from '../nav.config'
import RedesignShell from '../RedesignShell.vue'
import { keadaanSidebar } from '../sidebarState'

import { pindahPenuh } from '../pindahPenuh'

import { STUB_HOST_SHELL } from './shellJaringan'
import { resetShellGlobal } from './shellReset'
import { createShellRouter, loginAs } from './shellTestUtils'

afterEach(() => {
  resetShellGlobal()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)
beforeEach(() => {
  vi.mocked(authService.logout).mockReset().mockResolvedValue(undefined)
})
afterEach(() => vi.restoreAllMocks())

const menuDari = (groups: NavGroup[]) => groups.flatMap((g) => g.items.map((i) => i.label))

async function pasangShell() {
  loginAs(Role.SUPER_ADMIN, { name: 'Admin Uji' })
  const router = createShellRouter()
  await router.push('/pegawai')
  await router.isReady()
  const wrapper = mount(RedesignShell, {
    slots: { default: '<p>isi</p>' },
    global: { plugins: [router], stubs: STUB_HOST_SHELL },
    attachTo: document.body,
  })
  await flushPromises()
  const sidebar = wrapper.findComponent(AppSidebar)
  const awal = menuDari(sidebar.props('groups') as NavGroup[])
  const navAwal = () => [...document.body.querySelectorAll('[data-testid="nav-main"] a, [data-testid="nav-main"] button')].map((e) => e.textContent?.trim())

  // Pantau SEMUA render: perubahan prop sinkron + setiap batch mutasi DOM menu.
  const propSelamaKeluar: string[][] = []
  const namaSelamaKeluar: string[] = []
  watch(() => sidebar.props('groups') as NavGroup[], (g) => propSelamaKeluar.push(menuDari(g)), { flush: 'sync' })
  watch(() => sidebar.props('userName') as string, (n) => namaSelamaKeluar.push(n), { flush: 'sync' })
  const domSelamaKeluar: (string | undefined)[][] = []
  const amat = new MutationObserver(() => domSelamaKeluar.push(navAwal()))
  amat.observe(document.body.querySelector('[data-testid="nav-main"]') as Node, { childList: true, subtree: true, characterData: true })
  return { wrapper, router, awal, navAwal: navAwal(), propSelamaKeluar, namaSelamaKeluar, domSelamaKeluar, amat }
}

describe('RedesignShell — keluar tanpa celah (CR-206)', () => {
  it('Keluar: menu & nama dibekukan sepanjang API logout + muat halaman login; lapisan "Keluar…" inert; login tercapai; reset sidebar jalan', async () => {
    const s = await pasangShell()
    expect(s.awal).toContain('Daftar Pegawai')

    let selesaiLogout!: () => void
    vi.mocked(authService.logout).mockImplementation(() => new Promise<void>((r) => (selesaiLogout = r)))
    // Halaman login "masih diunduh": navigasi ke login ditahan sampai dilepas.
    let lepasLogin!: () => void
    const tahan = new Promise<void>((r) => (lepasLogin = r))
    s.router.beforeResolve(async (to) => {
      if (to.name === 'login') await tahan
    })
    keadaanSidebar.gulirNav = 300

    await s.wrapper.get('[data-testid="user-menu"]').trigger('click')
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-testid="nav-logout"]')?.click()
    await flushPromises()

    // Fase 1: API logout berjalan → lapisan tampil, shell inert, menu tetap.
    expect(document.body.querySelector('[data-testid="shell-keluar"]')).not.toBeNull()
    expect(document.body.querySelector('[data-testid="shell-keluar-status"]')?.textContent).toBe('Keluar…')
    expect(s.wrapper.get('[data-testid="shell-isi"]').attributes('inert')).toBeDefined()

    // Fase 2: sesi sudah dikosongkan (peran null), halaman login belum selesai dimuat.
    selesaiLogout()
    await flushPromises()
    expect(useAuthStore().role).toBeNull()
    expect(s.router.currentRoute.value.name).not.toBe('login')
    expect(menuDari(s.wrapper.findComponent(AppSidebar).props('groups') as NavGroup[])).toEqual(s.awal)
    expect(keadaanSidebar.gulirNav).toBe(0)

    lepasLogin()
    await flushPromises()
    expect(s.router.currentRoute.value.name).toBe('login')

    s.amat.disconnect()
    for (const menu of s.propSelamaKeluar) expect(menu).toEqual(s.awal)
    for (const nama of s.namaSelamaKeluar) expect(nama).toBe('Admin Uji')
    for (const dom of s.domSelamaKeluar) expect(dom).toEqual(s.navAwal)
    expect(authService.logout).toHaveBeenCalledTimes(1)
  })

  it('logout gagal (jaringan/500) → tetap di halaman, pesan + "Coba lagi" yang berhasil keluar (CR-360)', async () => {
    const s = await pasangShell()
    vi.mocked(authService.logout).mockRejectedValueOnce(new Error('jaringan putus'))
    await s.wrapper.get('[data-testid="user-menu"]').trigger('click')
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-testid="nav-logout"]')?.click()
    await flushPromises()
    expect(useAuthStore().isAuthenticated).toBe(true)
    expect(s.router.currentRoute.value.path).toBe('/pegawai')
    expect(document.body.querySelector('[data-testid="shell-keluar"]')).toBeNull()
    const pesan = useToast().items.value.at(-1)
    expect(pesan?.message).toContain('Gagal keluar')

    pesan?.action?.onClick()
    await flushPromises()
    expect(s.router.currentRoute.value.name).toBe('login')
  })

  it('klik Keluar dua kali selama proses → logout hanya sekali', async () => {
    const s = await pasangShell()
    let selesai!: () => void
    vi.mocked(authService.logout).mockImplementation(() => new Promise<void>((r) => (selesai = r)))
    await s.wrapper.get('[data-testid="user-menu"]').trigger('click')
    await flushPromises()
    const tombol = document.body.querySelector<HTMLElement>('[data-testid="nav-logout"]')
    tombol?.click()
    await flushPromises()
    tombol?.click()
    await flushPromises()
    selesai()
    await flushPromises()
    expect(authService.logout).toHaveBeenCalledTimes(1)
  })

  it('jalur sesi habis (clearSession langsung, mis. authFailureHandler): menu tidak pernah kosong/tanpa peran, lapisan tampil', async () => {
    const s = await pasangShell()
    useAuthStore().clearSession()
    await flushPromises()
    s.amat.disconnect()
    expect(document.body.querySelector('[data-testid="shell-keluar"]')).not.toBeNull()
    for (const menu of s.propSelamaKeluar) expect(menu).toEqual(s.awal)
    for (const dom of s.domSelamaKeluar) expect(dom).toEqual(s.navAwal)
    expect(menuDari(s.wrapper.findComponent(AppSidebar).props('groups') as NavGroup[])).toEqual(s.awal)
  })

  it('R1 catatan 2: wadah live region status selalu ada; kosong sebelum keluar, "Keluar…" sesudahnya', async () => {
    const s = await pasangShell()
    const status = () => document.body.querySelector('[data-testid="shell-keluar-status"]')
    expect(status()?.getAttribute('role')).toBe('status')
    expect(status()?.textContent).toBe('')
    useAuthStore().clearSession()
    await flushPromises()
    expect(status()?.textContent).toBe('Keluar…')
    s.amat.disconnect()
  })
})

describe('RedesignShell — lapisan "Keluar…" tidak tertinggal (CR-206 R1-1)', () => {
  const ke = () => vi.spyOn(pindahPenuh, 'ke').mockImplementation(() => {})
  /** Halaman login "gagal dimuat" sebanyak `kali` percobaan (guard melempar, seperti chunk gagal). */
  function gagalkanLogin(router: Awaited<ReturnType<typeof pasangShell>>['router'], kali: number) {
    let sisa = kali
    router.beforeResolve((to) => {
      if (to.name === 'login' && sisa > 0) {
        sisa--
        throw new Error('chunk login gagal')
      }
    })
    router.onError(() => {})
  }

  it('(a) Keluar → push ke login gagal → dicoba replace sekali → berhasil ke login; tanpa penolakan tak tertangani', async () => {
    const s = await pasangShell()
    const spy = ke()
    gagalkanLogin(s.router, 1)
    await s.wrapper.get('[data-testid="user-menu"]').trigger('click')
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-testid="nav-logout"]')?.click()
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    expect(s.router.currentRoute.value.name).toBe('login')
    expect(spy).not.toHaveBeenCalled()
    s.amat.disconnect()
  })

  it('(a) Keluar → push DAN replace ke login gagal → pindah penuh ke /login (tidak terkunci di balik lapisan)', async () => {
    const s = await pasangShell()
    const spy = ke()
    gagalkanLogin(s.router, 99)
    await s.wrapper.get('[data-testid="user-menu"]').trigger('click')
    await flushPromises()
    document.body.querySelector<HTMLElement>('[data-testid="nav-logout"]')?.click()
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    expect(spy).toHaveBeenCalledTimes(1)
    expect(spy).toHaveBeenCalledWith('/login')
    s.amat.disconnect()
  })

  it('(b) sesi dikosongkan tanpa push (mis. 403 password_change_required lalu /auth/me gagal) → shell sendiri ke login + redirect', async () => {
    const s = await pasangShell()
    const spy = ke()
    useAuthStore().clearSession()
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    expect(s.router.currentRoute.value.name).toBe('login')
    expect(s.router.currentRoute.value.query.redirect).toBe('/pegawai')
    expect(spy).not.toHaveBeenCalled()
    s.amat.disconnect()
  })

  it('(c) jalur authFailureHandler: clearSession + push login gagal → replace ulang berhasil; gagal terus → pindah penuh', async () => {
    const s = await pasangShell()
    const spy = ke()
    gagalkanLogin(s.router, 1)
    useAuthStore().clearSession()
    void s.router.push({ name: 'login', query: { redirect: '/pegawai' } }).catch(() => {})
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    expect(s.router.currentRoute.value.name).toBe('login')
    expect(spy).not.toHaveBeenCalled()
    s.amat.disconnect()

    const t = await pasangShell()
    gagalkanLogin(t.router, 99)
    useAuthStore().clearSession()
    void t.router.push({ name: 'login', query: { redirect: '/pegawai' } }).catch(() => {})
    await flushPromises()
    await new Promise((r) => setTimeout(r, 0))
    await flushPromises()
    expect(spy).toHaveBeenCalledWith('/login?redirect=/pegawai')
    t.amat.disconnect()
  })
})
