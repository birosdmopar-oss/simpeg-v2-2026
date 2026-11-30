/**
 * CR-196 — shell V5: breadcrumb bawaan dari judul rute (K12), 403 di dalam shell (K9; rute & guard tetap), wadah toast
 * global dipasang sekali (K4) + perilaku toast tambahan (jeda saat hover/fokus, fokus kembali, × di luar live region,
 * klik × tidak dianggap klik di luar dialog), logo tanpa cincin (U-a), latar ambient & navbar tanpa pita.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'

vi.mock('@/lib/axios', async (asli) => {
  const a = await asli<typeof import('@/lib/axios')>()
  const { adapterPenolakShell } = await import('./shellJaringan')
  return { ...a, api: a.createApiClient({ adapter: adapterPenolakShell }) }
})
vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn().mockResolvedValue(undefined), changePassword: vi.fn() },
}))

import { Role } from '@/features/auth/types'
import App from '@/App.vue'
import ForbiddenView from '@/shared/views/ForbiddenView.vue'
import { UiToastViewport, useToast } from '@/shared/ui'

import RedesignShell from '../RedesignShell.vue'

import { STUB_HOST_SHELL } from './shellJaringan'
import { resetShellGlobal } from './shellReset'
import { createShellRouter, loginAs } from './shellTestUtils'

enableAutoUnmount(afterEach)

beforeEach(() => {
  resetShellGlobal()
  useToast().clear()
})

async function pasangShell(path: string, breadcrumbs?: { label: string }[]) {
  loginAs(Role.SUPER_ADMIN)
  const router = createShellRouter()
  router.addRoute({ path: '/uji-judul', name: 'uji-judul', component: { render: () => null }, meta: { title: 'Hari Libur' } })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(RedesignShell, {
    props: { breadcrumbs },
    slots: { default: '<p>isi</p>' },
    global: { plugins: [router], stubs: STUB_HOST_SHELL },
    attachTo: document.body,
  })
  await flushPromises()
  return { wrapper, router }
}

describe('Shell V5 — breadcrumb bawaan (K12)', () => {
  it('tanpa prop: "Beranda / <meta.title>" dengan Beranda bertaut ke home dan ruas akhir aria-current', async () => {
    const { wrapper } = await pasangShell('/uji-judul')
    const nav = wrapper.get('[data-testid="shell-breadcrumb"]')
    expect(nav.findAll('li').map((li) => li.text())).toEqual(['Beranda', 'Hari Libur'])
    expect(nav.get('a').attributes('href')).toBe('/')
    expect(nav.get('[aria-current="page"]').text()).toBe('Hari Libur')
  })

  it('halaman yang mengirim breadcrumbs tetap memakai isinya', async () => {
    const { wrapper } = await pasangShell('/uji-judul', [{ label: 'Home' }, { label: 'Layanan' }, { label: 'Cuti' }])
    expect(wrapper.get('[data-testid="shell-breadcrumb"]').findAll('li').map((li) => li.text())).toEqual(['Home', 'Layanan', 'Cuti'])
  })

  it('latar ambient V5 + navbar sticky tanpa pita gradien; logo Kemenpar tanpa cincin (U-a)', async () => {
    const { wrapper } = await pasangShell('/')
    expect(wrapper.get('[data-testid="app-shell"]').classes()).toContain('ambient-v5')
    expect(wrapper.get('[data-testid="app-shell"]').classes()).not.toContain('app-canvas')
    const sticky = wrapper.get('[data-testid="app-topbar-sticky"]')
    expect(sticky.classes()).toContain('navbar-sela')
    expect(sticky.classes().some((c) => c.startsWith('bg-gradient') || c.startsWith('from-'))).toBe(false)
    const logo = wrapper.get('[data-testid="sidebar-logo"]')
    expect(logo.attributes('alt')).toBe('Logo Kementerian Pariwisata')
    expect(logo.classes().some((c) => c.startsWith('ring'))).toBe(false)
    expect(wrapper.get('[data-testid="app-topbar"]').classes()).toEqual(expect.arrayContaining(['glass-regular', 'rounded-full']))
  })
})

describe('403 di dalam shell (K9)', () => {
  it('ForbiddenView dibungkus RedesignShell: sidebar + topbar ada, State Message no-permission ber-h1, tombol Kembali ke Beranda', async () => {
    loginAs(Role.PEGAWAI)
    const router = createShellRouter()
    router.addRoute({ path: '/403', name: 'forbidden', component: ForbiddenView, meta: { title: 'Akses ditolak' } })
    await router.push('/403')
    await router.isReady()
    const wrapper = mount(ForbiddenView, { global: { plugins: [router], stubs: STUB_HOST_SHELL }, attachTo: document.body })
    await flushPromises()

    expect(wrapper.find('[data-testid="app-sidebar"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="app-topbar"]').exists()).toBe(true)
    const pesan = wrapper.get('[data-ui="state-message"]')
    expect(pesan.attributes('data-state')).toBe('no-permission')
    expect(pesan.get('h1').text()).toBe('Akses ditolak')
    expect(pesan.text()).toContain('Role akun Anda tidak memiliki hak akses ke halaman ini.')
    expect(wrapper.get('[data-testid="forbidden-home"]').attributes('href')).toBe('/')
    expect(wrapper.text()).not.toMatch(/\b403\b/)
  })

  it('rute /403 dan guard tidak berubah (rute bernama forbidden menunjuk ForbiddenView)', async () => {
    const { default: router } = await import('@/router')
    const rute = router.getRoutes().find((r) => r.path === '/403')
    expect(rute?.name).toBe('forbidden')
    expect(rute?.meta.title).toBe('Akses ditolak')
  })
})

describe('Toast global (K4) + perilaku tambahan', () => {
  beforeEach(() => vi.useFakeTimers())
  afterEach(() => vi.useRealTimers())

  it('App memasang tepat satu UiToastViewport', async () => {
    const router = createShellRouter()
    await router.push('/login')
    const w = mount(App, { global: { plugins: [router] }, attachTo: document.body })
    await flushPromises()
    expect(w.findAll('[data-ui="toast-viewport"]')).toHaveLength(1)
  })

  it('× berada di luar live region; live region hanya berisi teks; × berlabel pesan', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().success('Agama berhasil disimpan.')
    await nextTick()
    expect(w.get('[data-region="polite"]').find('button').exists()).toBe(false)
    expect(w.get('[data-region="polite"]').text()).toBe('Agama berhasil disimpan.')
    const tutup = w.get('[data-ui="toast"] button')
    expect(tutup.attributes('aria-label')).toBe('Tutup notifikasi: Agama berhasil disimpan.')
    expect(w.get('section').attributes('aria-live')).toBe('off')
  })

  it('hitung mundur berhenti saat hover/fokus dan berlanjut setelahnya', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().success('Tersimpan.')
    await nextTick()
    const kartu = w.get('[data-ui="toast"]')
    vi.advanceTimersByTime(3000)
    await kartu.trigger('mouseenter')
    vi.advanceTimersByTime(10_000)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(1)
    await kartu.trigger('mouseleave')
    vi.advanceTimersByTime(2500)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(0)
  })

  it('warning memakai ikon *-strong', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().warning('Periksa kembali.')
    await nextTick()
    expect(w.get('[data-ui="toast"] svg').classes()).toContain('text-warning-strong')
  })

  it('fokus kembali ke elemen sebelumnya setelah toast ditutup dengan ×', async () => {
    vi.useRealTimers() // fokus jsdom tidak stabil di bawah timer palsu
    const pemicu = document.createElement('button')
    pemicu.textContent = 'Simpan'
    document.body.appendChild(pemicu)
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().error('Gagal menyimpan.')
    await nextTick()
    pemicu.focus()
    const tutup = w.get('[data-ui="toast"] button').element as HTMLButtonElement
    tutup.focus()
    tutup.click()
    await nextTick()
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(0)
    expect(document.activeElement).toBe(pemicu)
    pemicu.remove()
  })

  it('pointerdown di kartu tidak merambat ke document (klik × tidak menutup dialog radix yang terbuka)', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().error('Gagal.')
    await nextTick()
    const diDokumen = vi.fn()
    document.addEventListener('pointerdown', diDokumen)
    w.get('[data-ui="toast"] button').element.dispatchEvent(new Event('pointerdown', { bubbles: true }))
    document.removeEventListener('pointerdown', diDokumen)
    expect(diDokumen).not.toHaveBeenCalled()
  })
})

