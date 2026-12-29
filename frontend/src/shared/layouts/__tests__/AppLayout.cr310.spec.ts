/**
 * CR-310 — kerangka aplikasi sebagai layout rute induk: dipasang sekali, halaman dirender lewat `<RouterView>`;
 * `<RedesignShell>` di dalam halaman hanya meneruskan breadcrumb. Yang dikunci di sini: jumlah panggilan API host kerangka
 * per navigasi (lonceng, Halo, popup form digital/survei), polling 180 dtk + jeda saat tab tersembunyi, dan pemicu ulang
 * hanya saat PATH berpindah ke halaman terkait. Jaringan hermetik: setiap request dicatat lalu ditolak (`shellJaringan`).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h } from 'vue'
import { createMemoryHistory, createRouter, RouterView, type RouteRecordRaw, type Router } from 'vue-router'

vi.mock('@/lib/axios', async (asli) => {
  const a = await asli<typeof import('@/lib/axios')>()
  const { adapterPenolakShell } = await import('./shellJaringan')
  return { ...a, api: a.createApiClient({ adapter: adapterPenolakShell }) }
})

import { Role, type RoleCode } from '@/features/auth/types'
import { INTERVAL_RINGKASAN_MS } from '@/features/halo-simpeg/constants'
import { INTERVAL_POLLING_MS } from '@/features/notifikasi/composables/useRingkasanNotifikasi'

import AppLayout from '../AppLayout.vue'
import RedesignShell from '../RedesignShell.vue'

import { requestShell } from './shellJaringan'
import { resetShellGlobal } from './shellReset'
import { createShellRouter, loginAs } from './shellTestUtils'

const LONCENG = 'get /notifikasi/ringkasan'
const HALO = 'get /halo-simpeg/tiket/ringkasan'
const FORM = 'get /form-digital/saya'
const SURVEI = 'get /survei-layanan/saya'
const jumlah = (req: string): number => requestShell.filter((r) => r === req).length

/** Halaman contoh: memakai `<RedesignShell :breadcrumbs>` seperti semua view berlogin. */
const halaman = (nama: string, jejak?: string) =>
  defineComponent({
    name: `Halaman${nama}`,
    setup: () => () => h(RedesignShell, { breadcrumbs: jejak ? [{ label: 'Beranda', to: '/' }, { label: jejak }] : undefined }, () => h('p', { 'data-testid': 'isi' }, nama)),
  })

const PATH = ['/a', '/b', '/c', '/d', '/e']
/** Halaman uji + rute tiruan menu sidebar (`createShellRouter`) supaya tautan menu ter-resolve. */
const anak = (): RouteRecordRaw[] => {
  const milikUji: RouteRecordRaw[] = halamanUji()
  const path = new Set(milikUji.map((r) => r.path))
  return [...milikUji, ...createShellRouter().options.routes.filter((r) => !path.has(r.path))]
}
const halamanUji = (): RouteRecordRaw[] => [
  { path: '/', name: 'home', component: halaman('Beranda'), meta: { title: 'Beranda' } },
  ...PATH.map((p) => ({ path: p, component: halaman(p, `Halaman ${p}`), meta: { title: `Judul ${p}` } })),
  { path: '/notifikasi', component: halaman('notifikasi') },
  { path: '/notifikasi/butuh-approval', component: halaman('butuh') },
  { path: '/halo-simpeg', component: halaman('halo') },
  { path: '/login', name: 'login', component: { render: () => h('div', 'login') } },
]

/** `layout` = rute anak di bawah `AppLayout` (CR-310); tanpa layout = cara lama: tiap halaman memasang kerangkanya sendiri. */
async function pasang(role: RoleCode, layout: boolean): Promise<{ router: Router; wrapper: ReturnType<typeof mount> }> {
  loginAs(role, { nip: '000000000000000001' })
  const router = createRouter({
    history: createMemoryHistory(),
    // Seperti router asli: /login di luar layout (tanpa kerangka).
    routes: layout ? [{ path: '/_kerangka', component: AppLayout, children: anak().filter((r) => r.name !== 'login') }, ...anak().filter((r) => r.name === 'login')] : anak(),
  })
  await router.push('/')
  await router.isReady()
  // Host popup di-stub bawaan (src/test/setup.ts); di sini komponen aslinya yang diuji.
  const wrapper = mount({ render: () => h(RouterView) }, { global: { plugins: [router], stubs: { InteraksiPopupHost: false } }, attachTo: document.body })
  await flushPromises()
  return { router, wrapper }
}

async function limaNavigasi(router: Router): Promise<void> {
  for (const p of PATH) {
    await router.push(p)
    await flushPromises()
  }
}

function setTerlihat(terlihat: boolean): void {
  Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => (terlihat ? 'visible' : 'hidden') })
  document.dispatchEvent(new Event('visibilitychange'))
}

beforeEach(() => {
  window.localStorage.clear()
  vi.spyOn(console, 'warn').mockImplementation(() => undefined)
})
afterEach(() => {
  vi.useRealTimers()
  vi.restoreAllMocks()
  Reflect.deleteProperty(document, 'visibilityState')
  resetShellGlobal()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('jumlah panggilan API host kerangka untuk 5 navigasi', () => {
  it('pembanding (cara lama, tanpa layout rute): kerangka dipasang ulang tiap halaman → lonceng dan Halo dimuat ulang per halaman', async () => {
    const { router, wrapper } = await pasang(Role.PEGAWAI, false)
    const kerangkaAwal = wrapper.get('[data-testid="app-shell"]').element
    await limaNavigasi(router)
    expect(wrapper.get('[data-testid="app-shell"]').element).not.toBe(kerangkaAwal)
    // Awal + 5 navigasi = 6 pemasangan kerangka → 6 muat ringkasan lonceng dan Halo (keadaan sebelum CR-310).
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([6, 6])
    // Popup form digital/survei: sebelum CR-310 juga 6×; kunci sesi menahannya di 1× walau kerangka dipasang ulang.
    expect([jumlah(FORM), jumlah(SURVEI)]).toEqual([1, 1])
  })

  it('SESUDAH (layout rute): kerangka dipasang sekali; lonceng, Halo, form digital, survei masing-masing 1× untuk awal + 5 navigasi', async () => {
    const { router, wrapper } = await pasang(Role.PEGAWAI, true)
    const kerangkaAwal = wrapper.get('[data-testid="app-shell"]').element
    const sidebarAwal = wrapper.get('[data-testid="nav-main"]').element
    expect(wrapper.findAll('[data-testid="app-shell"]')).toHaveLength(1)

    await limaNavigasi(router)

    expect(wrapper.findAll('[data-testid="app-shell"]')).toHaveLength(1)
    expect(wrapper.get('[data-testid="app-shell"]').element).toBe(kerangkaAwal)
    expect(wrapper.get('[data-testid="nav-main"]').element).toBe(sidebarAwal)
    expect(wrapper.get('main#main-content [data-testid="isi"]').text()).toBe('/e')
    expect({ lonceng: jumlah(LONCENG), halo: jumlah(HALO), form: jumlah(FORM), survei: jumlah(SURVEI) }).toEqual({ lonceng: 1, halo: 1, form: 1, survei: 1 })
    expect(requestShell.filter((r) => r.includes('fcm-token'))).toEqual([])
  })

  it('role tanpa popup (Super Admin): tidak ada panggilan form digital/survei; ringkasan tetap 1×', async () => {
    const { router } = await pasang(Role.SUPER_ADMIN, true)
    await limaNavigasi(router)
    expect({ lonceng: jumlah(LONCENG), halo: jumlah(HALO), form: jumlah(FORM), survei: jumlah(SURVEI) }).toEqual({ lonceng: 1, halo: 1, form: 0, survei: 0 })
  })
})

describe('perilaku kerangka tetap sama di bawah layout rute', () => {
  it('breadcrumb halaman diteruskan ke kerangka induk dan berganti per halaman; tanpa breadcrumb → judul rute', async () => {
    const { router, wrapper } = await pasang(Role.SUPER_ADMIN, true)
    const jejak = () => wrapper.get('[data-testid="shell-breadcrumb"]').text()
    expect(jejak()).toContain('Beranda')

    await router.push('/a')
    await flushPromises()
    expect(jejak()).toContain('Halaman /a')
    await router.push('/b')
    await flushPromises()
    expect(jejak()).toContain('Halaman /b')
    expect(jejak()).not.toContain('Halaman /a')
    expect(wrapper.findAll('[data-testid="shell-breadcrumb"]')).toHaveLength(1)
  })

  it('pindah halaman menutup drawer menu mobile dan menandai menu aktif yang baru', async () => {
    const { router, wrapper } = await pasang(Role.SUPER_ADMIN, true)
    await wrapper.get('[data-testid="topbar-open-menu"]').trigger('click')
    expect(wrapper.find('[data-testid="sidebar-overlay"]').exists()).toBe(true)
    await router.push('/a')
    await flushPromises()
    expect(wrapper.find('[data-testid="sidebar-overlay"]').exists()).toBe(false)
  })

  it('halaman yang dipasang sendiri (tanpa layout) tetap merender kerangka lengkap satu kali', async () => {
    const { wrapper } = await pasang(Role.SUPER_ADMIN, false)
    expect(wrapper.findAll('[data-testid="app-shell"]')).toHaveLength(1)
    expect(wrapper.find('main#main-content [data-testid="isi"]').exists()).toBe(true)
  })
})

describe('penyegaran ringkasan: polling 180 dtk, jeda saat tersembunyi, PATH halaman terkait', () => {
  it('interval polling lonceng dan Halo = 180 detik', () => {
    expect(INTERVAL_POLLING_MS).toBe(180_000)
    expect(INTERVAL_RINGKASAN_MS).toBe(180_000)
  })

  it('tanpa navigasi: muat ulang tepat tiap 180 dtk (bukan 60 dtk)', async () => {
    vi.useFakeTimers()
    const { router } = await pasang(Role.PEGAWAI, true)
    await limaNavigasi(router)
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([1, 1])

    await vi.advanceTimersByTimeAsync(179_000)
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([1, 1])
    await vi.advanceTimersByTimeAsync(1_000)
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([2, 2])
    await vi.advanceTimersByTimeAsync(180_000)
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([3, 3])
  })

  it('tab tersembunyi: polling dijeda; kembali terlihat: muat segera', async () => {
    vi.useFakeTimers()
    await pasang(Role.PEGAWAI, true)
    setTerlihat(false)
    await vi.advanceTimersByTimeAsync(180_000 * 3)
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([1, 1])

    setTerlihat(true)
    await vi.advanceTimersByTimeAsync(0)
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([2, 2])
  })

  it('ganti query/hash di halaman yang sama tidak memuat ulang; PATH ke /notifikasi… memuat lonceng; ke /halo-simpeg memuat Halo', async () => {
    const { router } = await pasang(Role.PEGAWAI, true)
    await router.push('/a')
    await router.push('/a?tab=2')
    await router.push('/a?tab=3#x')
    await flushPromises()
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([1, 1])

    await router.push('/notifikasi')
    await flushPromises()
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([2, 1])
    await router.push('/notifikasi?halaman=2')
    await flushPromises()
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([2, 1])
    await router.push('/notifikasi/butuh-approval')
    await flushPromises()
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([3, 1])

    await router.push('/halo-simpeg')
    await flushPromises()
    expect([jumlah(LONCENG), jumlah(HALO)]).toEqual([3, 2])
  })
})

describe('popup form digital/survei sekali per sesi', () => {
  it('kerangka terpasang ulang pada sesi yang sama tidak memuat ulang; sesi baru (login lagi) memuat lagi', async () => {
    const pertama = await pasang(Role.PEGAWAI, true)
    expect([jumlah(FORM), jumlah(SURVEI)]).toEqual([1, 1])

    // Sesi yang sama: kerangka dilepas lalu dipasang lagi (mis. ke halaman tanpa kerangka lalu kembali).
    await pertama.router.push('/login')
    await flushPromises()
    expect(pertama.wrapper.find('[data-testid="app-shell"]').exists()).toBe(false)
    await pertama.router.push('/a')
    await flushPromises()
    expect(pertama.wrapper.find('[data-testid="app-shell"]').exists()).toBe(true)
    expect([jumlah(FORM), jumlah(SURVEI)]).toEqual([1, 1])
    pertama.wrapper.unmount()

    // Sesi baru (objek pengguna baru di store).
    await pasang(Role.PEGAWAI, true)
    expect([jumlah(FORM), jumlah(SURVEI)]).toEqual([2, 2])
  })
})
