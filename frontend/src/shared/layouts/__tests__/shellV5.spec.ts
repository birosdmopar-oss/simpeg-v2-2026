/**
 * CR-196 — shell V5: breadcrumb bawaan dari judul rute (K12), 403 di dalam shell (K9; rute & guard tetap), wadah toast
 * global dipasang sekali (K4) + perilaku toast tambahan (jeda saat hover/fokus, fokus kembali, × di luar live region,
 * klik × tidak dianggap klik di luar dialog), logo tanpa cincin (U-a), latar ambient & navbar tanpa pita.
 */
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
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

import { authService } from '@/features/auth/services/auth.service'
import { Role } from '@/features/auth/types'
import App from '@/App.vue'
import ForbiddenView from '@/shared/views/ForbiddenView.vue'
import { UiToastViewport, useToast } from '@/shared/ui'
import { ukuranStateToast } from '@/shared/ui/useToast'

import RedesignShell from '../RedesignShell.vue'

import { STUB_HOST_SHELL } from './shellJaringan'
import { resetShellGlobal } from './shellReset'
import { createShellRouter, loginAs } from './shellTestUtils'

const cssUtama = readFileSync(resolve(__dirname, '../../../assets/main.css'), 'utf-8')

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

  it('pemisah "/" memakai teks alternatif kosong (tidak dibacakan), dengan cadangan untuk peramban lama (R1 P1)', async () => {
    const { wrapper } = await pasangShell('/uji-judul')
    const li = wrapper.get('[data-testid="shell-breadcrumb"]').findAll('li')
    expect(li[0]!.classes()).not.toContain('breadcrumb-pemisah')
    expect(li[1]!.classes()).toContain('breadcrumb-pemisah')
    const aturan = cssUtama.slice(cssUtama.indexOf('.breadcrumb-pemisah::before'))
    expect(aturan.slice(0, aturan.indexOf('}'))).toMatch(/content: '\/';\s*content: '\/' \/ '';/)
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

  it('CR-203: tombol ciut di DALAM header panel (rata kanan, sejajar logo), bukan mengambang di luar; saat ciut di bawah logo', async () => {
    const { wrapper } = await pasangShell('/')
    const panel = wrapper.get('[data-testid="sidebar-panel"]')
    const header = panel.get('[data-testid="sidebar-header"]')
    const tombol = wrapper.get('[data-testid="sidebar-collapse"]')
    expect(header.element.contains(tombol.element)).toBe(true)
    expect(tombol.element.parentElement).toBe(header.element)
    // Rata kanan: logo di awal baris, tombol elemen terakhir dari header yang justify-between.
    expect(header.classes()).toContain('justify-between')
    expect(header.element.lastElementChild).toBe(tombol.element)
    const kelas = tombol.classes()
    expect(kelas.some((c) => c === 'absolute' || c.startsWith('-right-') || c.startsWith('-translate'))).toBe(false)
    expect(kelas.some((c) => c === 'border' || c.startsWith('border-') || c.startsWith('shadow'))).toBe(false)
    expect(kelas).toEqual(expect.arrayContaining(['h-[1.875rem]', 'w-[1.875rem]', 'rounded-v5-md', 'hidden', 'lg:inline-flex', 'focus-visible:ring-v5-blue']))
    expect(tombol.attributes('aria-label')).toBe('Ciutkan menu')
    expect(tombol.attributes('aria-expanded')).toBe('true')

    await tombol.trigger('click')
    const tombolCiut = wrapper.get('[data-testid="sidebar-collapse"]')
    expect(tombolCiut.attributes('aria-label')).toBe('Perluas menu')
    expect(tombolCiut.attributes('aria-expanded')).toBe('false')
    // Ciut (tanpa frame Figma): header bertumpuk — logo di atas, tombol » di bawahnya, tetap di dalam panel.
    const headerCiut = wrapper.get('[data-testid="sidebar-header"]')
    expect(headerCiut.classes()).toEqual(expect.arrayContaining(['flex-col', 'justify-center']))
    expect(headerCiut.element.contains(tombolCiut.element)).toBe(true)
    expect(headerCiut.element.firstElementChild?.contains(wrapper.get('[data-testid="sidebar-logo"]').element)).toBe(true)
    await tombolCiut.trigger('click')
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
    // R2 (keputusan Horii): "403" besar seperti main — text-5xl, tebal, biru brand-primary (token V5 setara).
    const kode = pesan.get('[data-ui="state-code"]')
    expect(kode.text()).toBe('403')
    expect(kode.classes()).toEqual(expect.arrayContaining(['text-5xl', 'font-bold', 'text-brand-primary']))
    expect(kode.classes()).not.toContain('text-v5-text-muted')
  })

  it('rute /403 dan guard tidak berubah (rute bernama forbidden menunjuk ForbiddenView)', async () => {
    const { default: router } = await import('@/router')
    const rute = router.getRoutes().find((r) => r.path === '/403')
    expect(rute?.name).toBe('forbidden')
    expect(rute?.meta.title).toBe('Akses ditolak')
  })

  it('tamu yang membuka /403 diarahkan ke /login?redirect=/403 (guard tidak berubah)', async () => {
    setActivePinia(createPinia())
    vi.mocked(authService.me).mockRejectedValue({ status: 401, message: 'x', errors: null, isNetworkError: false, original: new Error('x') })
    const { default: router } = await import('@/router')
    await router.replace('/login')
    await router.push('/403')
    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query).toEqual({ redirect: '/403' })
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

  it('R1 P2: hover → fokus → mouse keluar: tetap berhenti selama fokus di toast; lanjut setelah fokus keluar', async () => {
    const luar = document.createElement('button')
    document.body.appendChild(luar)
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().success('Tersimpan.')
    await nextTick()
    const kartu = w.get('[data-ui="toast"]')
    await kartu.trigger('mouseenter')
    await kartu.trigger('focusin')
    await kartu.trigger('mouseleave')
    vi.advanceTimersByTime(20_000)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(1)
    // Fokus pindah antarelemen DI DALAM kartu tidak dihitung keluar.
    await kartu.trigger('focusout', { relatedTarget: kartu.get('button').element })
    vi.advanceTimersByTime(20_000)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(1)
    await kartu.trigger('focusout', { relatedTarget: luar })
    vi.advanceTimersByTime(5000)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(0)
    luar.remove()
  })

  it('R1 P2: fokus keluar saat mouse masih di atas kartu: tetap berhenti sampai mouse keluar', async () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    useToast().info('Info.')
    await nextTick()
    const kartu = w.get('[data-ui="toast"]')
    await kartu.trigger('focusin')
    await kartu.trigger('mouseenter')
    await kartu.trigger('focusout', { relatedTarget: null })
    vi.advanceTimersByTime(20_000)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(1)
    await kartu.trigger('mouseleave')
    vi.advanceTimersByTime(5000)
    await nextTick()
    expect(w.findAll('[data-ui="toast"]')).toHaveLength(0)
  })

  it('R1 P2: toast yang tergusur toast ke-4 ikut dibersihkan dari state timer/jeda', async () => {
    const t = useToast()
    const pertama = t.success('Satu.')
    t.pause(pertama)
    t.success('Dua.')
    t.success('Tiga.')
    t.success('Empat.')
    expect(t.items.value.map((x) => x.message)).toEqual(['Dua.', 'Tiga.', 'Empat.'])
    expect(ukuranStateToast()).toEqual({ timer: 3, sisa: 3, mulai: 3 })
    t.clear()
    expect(ukuranStateToast()).toEqual({ timer: 0, sisa: 0, mulai: 0 })
  })

  it('R2 P3-a: id toast yang tergusur saat di-hover/difokus dibuang dari Set jeda', async () => {
    const t = useToast()
    const w = mount(UiToastViewport, { attachTo: document.body })
    t.success('Satu.')
    await nextTick()
    const kartu = w.get('[data-ui="toast"]')
    await kartu.trigger('mouseenter')
    await kartu.trigger('focusin')
    expect((w.vm as unknown as { ukuranJeda: () => object }).ukuranJeda()).toEqual({ dihover: 1, difokus: 1 })
    t.success('Dua.')
    t.success('Tiga.')
    t.success('Empat.')
    await nextTick()
    expect(t.items.value.map((x) => x.message)).toEqual(['Dua.', 'Tiga.', 'Empat.'])
    expect((w.vm as unknown as { ukuranJeda: () => object }).ukuranJeda()).toEqual({ dihover: 0, difokus: 0 })
  })

  it('R2 P3-a: < lg di atas tepat di bawah navbar sticky (--sticky-top); ≥ lg bawah-tengah', () => {
    const w = mount(UiToastViewport, { attachTo: document.body })
    const kelas = w.get('[data-ui="toast-viewport"]').classes()
    expect(kelas).toEqual(expect.arrayContaining(['max-lg:top-[var(--sticky-top)]', 'lg:bottom-4', 'left-1/2', '-translate-x-1/2']))
    // Tidak ada posisi bawah tanpa awalan breakpoint (di seluler toast bawah menutupi paginasi).
    expect(kelas).not.toContain('bottom-4')
  })

  it('R1 P3: z-[45] (di bawah menu/dropdown radix z-50); naik ke z-[60] hanya saat dialog modal terbuka', async () => {
    vi.useRealTimers()
    const w = mount(UiToastViewport, { attachTo: document.body })
    const wadah = w.get('[data-ui="toast-viewport"]')
    expect(wadah.classes()).toEqual(expect.arrayContaining(['left-1/2', '-translate-x-1/2', 'z-[45]']))
    expect(wadah.attributes('data-lapisan')).toBe('halaman')
    const dialog = document.createElement('div')
    dialog.setAttribute('role', 'dialog')
    dialog.setAttribute('data-state', 'open')
    document.body.appendChild(dialog)
    await flushPromises()
    expect(wadah.attributes('data-lapisan')).toBe('dialog')
    expect(wadah.classes()).toContain('z-[60]')
    dialog.setAttribute('data-state', 'closed')
    await flushPromises()
    expect(wadah.attributes('data-lapisan')).toBe('halaman')
    dialog.remove()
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

