/**
 * CR-200 (F): sidebar dipasang ulang setiap pindah rute (tiap halaman membungkus RedesignShell sendiri). Posisi gulir
 * daftar menu dan submenu yang terbuka harus bertahan, dan item aktif yang berada di luar area menu digulir ke tampilan.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { FileText, HelpCircle, Settings } from 'lucide-vue-next'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import AppSidebar from '../AppSidebar.vue'
import type { NavGroup } from '../nav.config'
import { keadaanSidebar, resetKeadaanSidebar } from '../sidebarState'

enableAutoUnmount(afterEach)

const groups: NavGroup[] = [
  {
    key: 'utama',
    title: 'Utama',
    items: [
      { key: 'beranda', label: 'Beranda', icon: FileText, to: '/', phase: 1 },
      {
        key: 'laporan',
        label: 'Laporan',
        icon: FileText,
        phase: 2,
        children: [
          { key: 'lap-a', label: 'Laporan A', to: '/laporan/a' },
          { key: 'lap-b', label: 'Laporan B', to: '/laporan/b' },
        ],
      },
      { key: 'dokumen', label: 'Dokumen', icon: FileText, phase: 2, children: [{ key: 'dok-a', label: 'Dokumen A', to: '/dokumen/a' }] },
    ],
  },
  { key: 'bantuan', title: 'Pusat Bantuan', items: [{ key: 'faq', label: 'FAQ', icon: HelpCircle, to: '/faq', phase: 2 }] },
  { key: 'atur', title: 'Pengaturan', items: [{ key: 'pengaturan', label: 'Pengaturan', icon: Settings, to: '/pengaturan', phase: 2 }] },
]

function rect(top: number, height: number): DOMRect {
  return { top, bottom: top + height, height, left: 0, right: 240, width: 240, x: 0, y: top, toJSON: () => ({}) } as DOMRect
}

/** Kotak nav-main 100..600; item aktif di `atasAktif` (relatif viewport, dikurangi scrollTop nav saat ini). */
function tiruTataLetak(atasAktif: number) {
  return vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (this: HTMLElement) {
    if (this.dataset.testid === 'nav-main') return rect(100, 500)
    if (this.getAttribute('aria-current') === 'page') {
      const nav = this.closest<HTMLElement>('[data-testid="nav-main"]')
      return rect(atasAktif - (nav?.scrollTop ?? 0), 40)
    }
    return rect(0, 0)
  })
}

async function pasang(path: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: ['/', '/laporan/a', '/laporan/b', '/dokumen/a', '/faq', '/pengaturan'].map((p) => ({ path: p, component: { render: () => null } })),
  })
  await router.push(path)
  const w = mount(AppSidebar, {
    props: { groups, collapsed: false, mobileOpen: false, userName: 'Uji', userSubtitle: 'Pegawai' },
    global: { plugins: [router] },
    attachTo: document.body,
  })
  await flushPromises()
  return { w, nav: w.get('[data-testid="nav-main"]').element as HTMLElement }
}

beforeEach(() => resetKeadaanSidebar())
afterEach(() => vi.restoreAllMocks())

describe('AppSidebar — posisi gulir & item aktif (CR-200 F)', () => {
  it('posisi gulir daftar menu dipulihkan sesudah sidebar dipasang ulang (pindah halaman)', async () => {
    tiruTataLetak(300)
    const a = await pasang('/')
    a.nav.scrollTop = 420
    await a.w.get('[data-testid="nav-main"]').trigger('scroll')
    a.w.unmount()
    expect(keadaanSidebar.gulirNav).toBe(420)

    tiruTataLetak(420 + 300)
    const b = await pasang('/faq')
    expect(b.nav.scrollTop).toBe(420)
  })

  it('item aktif di bawah area menu → daftar menu digulir seperlunya sampai item terlihat', async () => {
    tiruTataLetak(900)
    const { nav } = await pasang('/pengaturan')
    // bawah item 940 − bawah nav 600 + ruang 16
    expect(nav.scrollTop).toBe(940 - 600 + 16)
    expect(keadaanSidebar.gulirNav).toBe(nav.scrollTop)
  })

  it('item aktif sudah terlihat → posisi pulihan tidak diubah', async () => {
    keadaanSidebar.gulirNav = 120
    tiruTataLetak(120 + 300)
    const { nav } = await pasang('/faq')
    expect(nav.scrollTop).toBe(120)
  })

  it('anak submenu aktif ikut dihitung; submenu grup aktif terbuka', async () => {
    tiruTataLetak(1000)
    const { w, nav } = await pasang('/laporan/b')
    expect(w.get('[aria-current="page"]').text()).toContain('Laporan B')
    expect(nav.scrollTop).toBe(1040 - 600 + 16)
  })

  it('submenu yang dibuka manual tetap terbuka sesudah pindah halaman', async () => {
    tiruTataLetak(300)
    const a = await pasang('/')
    const tombol = a.w.findAll('button[aria-expanded]').find((b) => b.text().includes('Dokumen'))
    await tombol?.trigger('click')
    expect(tombol?.attributes('aria-expanded')).toBe('true')
    a.w.unmount()

    const b = await pasang('/faq')
    const lagi = b.w.findAll('button[aria-expanded]').find((x) => x.text().includes('Dokumen'))
    expect(lagi?.attributes('aria-expanded')).toBe('true')
  })

  it('R2: reset (Keluar / sesi berakhir) lalu sidebar dilepas → posisi & submenu lama TIDAK ditulis balik', async () => {
    tiruTataLetak(300)
    const { w, nav } = await pasang('/')
    nav.scrollTop = 640
    await w.get('[data-testid="nav-main"]').trigger('scroll')
    const tombol = w.findAll('button[aria-expanded]').find((b) => b.text().includes('Dokumen'))
    await tombol?.trigger('click')
    expect(keadaanSidebar.gulirNav).toBe(640)
    expect(keadaanSidebar.submenuTerbuka.has('dokumen')).toBe(true)

    // Urutan nyata: clearSession/logout mereset dulu, baru router ke login melepas shell (onBeforeUnmount → simpanGulir).
    resetKeadaanSidebar()
    w.unmount()
    expect(keadaanSidebar.gulirNav).toBe(0)
    expect(keadaanSidebar.submenuTerbuka.size).toBe(0)

    // Sidebar baru (akun berikutnya) menyimpan lagi seperti biasa.
    const b = await pasang('/faq')
    b.nav.scrollTop = 120
    await b.w.get('[data-testid="nav-main"]').trigger('scroll')
    expect(keadaanSidebar.gulirNav).toBe(120)
  })
})
