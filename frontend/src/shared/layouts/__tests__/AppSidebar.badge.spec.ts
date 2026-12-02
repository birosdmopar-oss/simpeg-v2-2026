/**
 * Badge item menu `AppSidebar` (MAKE-073, AC-E08.12; CR-212): angka hitung `UiCountBadge` di kedua mode — penuh di kanan
 * label, ciut (desktop) menempel di sudut ikon (menggantikan titik penanda); > 99 → "99+"; jumlah lewat `aria-label`. Berlaku untuk semua item ber-badge. Di `main`
 * belum ada item ber-badge; badge Halo Simpeg (`sisipBadgeHalo`) baru dipasang di `RedesignShell.vue` sesudah README MAKE-071
 * beku, jadi test ini memakai `groups` tiruan.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { MessageCircle } from 'lucide-vue-next'
import { afterEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import AppSidebar from '../AppSidebar.vue'
import type { NavGroup } from '../nav.config'

enableAutoUnmount(afterEach)

const groups = (badge?: number): NavGroup[] => [
  {
    key: 'bantuan',
    title: 'Pusat Bantuan',
    items: [
      { key: 'halo', label: 'Halo Simpeg', icon: MessageCircle, to: '/halo-simpeg', phase: 8, ...(badge === undefined ? {} : { badge }) },
      { key: 'faq', label: 'FAQ', icon: MessageCircle, to: '/faq', phase: 2 },
    ],
  },
]

async function pasang(collapsed: boolean, badge?: number) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: ['/', '/halo-simpeg', '/faq'].map((path) => ({ path, component: { render: () => null } })),
  })
  await router.push('/')
  const w = mount(AppSidebar, {
    props: { groups: groups(badge), collapsed, mobileOpen: false, userName: 'Uji', userSubtitle: 'Pegawai' },
    global: { plugins: [router] },
    attachTo: document.body,
  })
  await flushPromises()
  return w
}

describe('AppSidebar — badge item (CR-212: angka hitung menggantikan titik)', () => {
  it('penuh: angka tampil di kanan label; aria-label tautan menyertakan jumlah', async () => {
    const w = await pasang(false, 4)
    const badge = w.get('[data-testid="nav-halo-badge"]')
    expect(badge.text()).toBe('4')
    expect(badge.attributes('aria-hidden')).toBe('true')
    expect(badge.classes()).not.toContain('absolute')
    expect(w.get('[data-testid="nav-halo"]').attributes('aria-label')).toBe('Halo Simpeg, 4 perlu perhatian')
  })

  it('ciut (desktop): angka tetap terlihat, menempel di sudut ikon; tanpa titik; aria-label menyertakan jumlah', async () => {
    const w = await pasang(true, 4)
    const badge = w.get('[data-testid="nav-halo-badge"]')
    expect(badge.text()).toBe('4')
    expect(badge.classes()).toEqual(expect.arrayContaining(['absolute', 'ring-2', 'ring-white']))
    expect(w.find('[data-testid="nav-halo-titik"]').exists()).toBe(false)
    expect(w.get('[data-testid="nav-halo"]').attributes('aria-label')).toBe('Halo Simpeg, 4 perlu perhatian')
  })

  it.each([
    [1, '1'],
    [99, '99'],
    [100, '99+'],
    [1234, '99+'],
  ])('angka %i → "%s" di kedua mode; aria-label memakai angka asli', async (n, teks) => {
    for (const ciut of [false, true]) {
      const w = await pasang(ciut, n)
      expect(w.get('[data-testid="nav-halo-badge"]').text()).toBe(teks)
      expect(w.get('[data-testid="nav-halo"]').attributes('aria-label')).toBe(`Halo Simpeg, ${n} perlu perhatian`)
      w.unmount()
    }
  })

  it.each([undefined, 0])('tanpa badge (%s): tanpa angka, tanpa aria-label tambahan di kedua mode', async (badge) => {
    for (const ciut of [false, true]) {
      const w = await pasang(ciut, badge)
      expect(w.find('[data-testid="nav-halo-badge"]').exists()).toBe(false)
      expect(w.get('[data-testid="nav-halo"]').attributes('aria-label')).toBeUndefined()
      w.unmount()
    }
  })

  it('item lain tanpa badge tidak terpengaruh', async () => {
    const w = await pasang(true, 4)
    expect(w.find('[data-testid="nav-faq-badge"]').exists()).toBe(false)
  })
})
