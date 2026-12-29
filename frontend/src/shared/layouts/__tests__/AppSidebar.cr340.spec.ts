/**
 * CR-340 — sidebar mengikuti Figma "Sidebar · Referensi GitHub (21 Des)" (3219:257152) dan komponen V5 · Menu Item
 * (2126:16002): item "Keluar" di dasar panel, keadaan item (aktif, induk ber-anak aktif, chevron, bullet anak), rel ciut.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { h } from 'vue'

import { Role } from '@/features/auth/types'

import AppSidebar from '../AppSidebar.vue'
import { buildNav } from '../nav.config'
import { resetKeadaanSidebar } from '../sidebarState'
import { createShellRouter, loginAs } from './shellTestUtils'

async function pasang(path: string, collapsed = false) {
  loginAs(Role.PEGAWAI)
  const router = createShellRouter()
  router.addRoute({ path: '/layanan/cuti', component: { render: () => h('div') } })
  await router.push(path)
  await router.isReady()
  const wrapper = mount(AppSidebar, {
    attachTo: document.body,
    global: { plugins: [router] },
    props: { groups: buildNav(Role.PEGAWAI, undefined, '197001011995011001'), collapsed, mobileOpen: false, userName: 'Tester', userSubtitle: '197001011995011001' },
  })
  await flushPromises()
  return wrapper
}

afterEach(() => {
  resetKeadaanSidebar()
  document.body.innerHTML = ''
  vi.restoreAllMocks()
})

describe('CR-340 — sidebar ikut frame Referensi GitHub', () => {
  it('item "Keluar" merah di dasar panel, di luar area gulir menu, memancarkan logout; menu profil tetap ada', async () => {
    const wrapper = await pasang('/')
    const keluar = wrapper.get('[data-testid="sidebar-keluar"]')
    expect(keluar.text()).toBe('Keluar')
    expect(keluar.classes()).toContain('text-danger')
    expect(keluar.find('svg').exists()).toBe(true)
    expect(wrapper.get('[data-testid="nav-main"]').element.contains(keluar.element)).toBe(false)
    expect(wrapper.get('[data-testid="sidebar-panel"]').element.lastElementChild).toBe(wrapper.get('[data-testid="sidebar-kaki"]').element)
    await keluar.trigger('click')
    expect(wrapper.emitted('logout')).toHaveLength(1)
    expect(wrapper.find('[data-testid="user-menu"]').exists()).toBe(true)
    wrapper.unmount()
  })

  it('anak aktif = tint + teks navy medium + bullet penuh; induknya navy medium tanpa latar, chevron ke bawah', async () => {
    const wrapper = await pasang('/layanan/cuti')
    const anak = wrapper.get('[data-testid="nav-layanan-cuti"]')
    expect(anak.attributes('aria-current')).toBe('page')
    expect(anak.classes()).toEqual(expect.arrayContaining(['bg-brand-secondary', 'font-medium', 'text-brand-primary', 'min-h-[2.375rem]']))
    expect(anak.get('span span').classes()).toContain('bg-brand-primary')
    expect(wrapper.get('[data-testid="nav-layanan-tb"] span span').classes()).toContain('border')

    const induk = wrapper.get('[data-testid="nav-layanan"]')
    expect(induk.classes()).toEqual(expect.arrayContaining(['font-medium', 'text-brand-primary']))
    expect(induk.classes()).not.toContain('bg-brand-secondary')
    expect(induk.attributes('aria-expanded')).toBe('true')
    const chevron = induk.findAll('svg').at(-1)
    expect(chevron?.classes()).not.toContain('-rotate-90')
    // Induk tertutup: chevron ke kanan.
    const presensi = wrapper.get('[data-testid="nav-presensi"]')
    expect(presensi.attributes('aria-expanded')).toBe('false')
    expect(presensi.findAll('svg').at(-1)?.classes()).toContain('-rotate-90')
    wrapper.unmount()
  })

  it('rel ciut: induk yang anaknya aktif diberi tint + titik penanda; "Keluar" tinggal ikon dengan label sr-only', async () => {
    const wrapper = await pasang('/layanan/cuti', true)
    const induk = wrapper.get('[data-testid="nav-layanan"]')
    expect(induk.classes()).toEqual(expect.arrayContaining(['bg-brand-secondary', 'w-[2.625rem]']))
    expect(wrapper.find('[data-testid="nav-layanan-titik"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="nav-presensi-titik"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="sidebar-keluar"] span').classes()).toContain('sr-only')
    wrapper.unmount()
  })
})
