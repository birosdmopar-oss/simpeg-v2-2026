/**
 * Submenu Notifikasi (CR-240, K-5): `NavChild.badge` di `AppSidebar` (angka `UiCountBadge`, aria "…, n perlu perhatian"),
 * badge induk, penyisip `sisipBadgeAnak`, dan penyaring `saringAksesApproval` (role 2 hanya bila `akses_approval`).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'

import { Role } from '@/features/auth/types'

import AppSidebar from '../AppSidebar.vue'
import { buildNav } from '../nav.config'
import { saringAksesApproval, sisipBadgeAnak, sisipBadgeMenu } from '../navBadge'

import { createShellRouter } from './shellTestUtils'

enableAutoUnmount(afterEach)

const anak = (groups: ReturnType<typeof buildNav>) => groups.flatMap((g) => g.items).find((i) => i.key === 'notifikasi')?.children?.map((c) => c.key) ?? []

describe('saringAksesApproval — role 2 butuh akses_approval (K-5)', () => {
  it('role 1/3: selalu tampil, tanpa menunggu ringkasan', () => {
    for (const role of [Role.SUPER_ADMIN, Role.ADMIN_SATKER]) {
      expect(anak(saringAksesApproval(buildNav(role), role, undefined))).toContain('notifikasi-butuh-approval')
    }
  })

  it('role 2: tanpa akses (atau ringkasan belum termuat) → hanya Notifikasi; dengan akses → ketiganya', () => {
    const dasar = buildNav(Role.PEGAWAI)
    expect(anak(saringAksesApproval(dasar, Role.PEGAWAI, false))).toEqual(['notifikasi-daftar'])
    expect(anak(saringAksesApproval(dasar, Role.PEGAWAI, undefined))).toEqual(['notifikasi-daftar'])
    expect(anak(saringAksesApproval(dasar, Role.PEGAWAI, true))).toEqual(['notifikasi-butuh-approval', 'notifikasi-histori-approval', 'notifikasi-daftar'])
  })

  it('role 6/7 tidak punya submenu approval; menu Notifikasi tetap tampil', () => {
    for (const role of [Role.PTT, Role.PPPK]) expect(anak(saringAksesApproval(buildNav(role), role, false))).toEqual(['notifikasi-daftar'])
  })
})

describe('sisipBadgeAnak', () => {
  it('memasang badge hanya di submenu itu; ≤ 0 / bukan angka menghapusnya; tidak mengubah input', () => {
    const dasar = buildNav(Role.SUPER_ADMIN)
    const hasil = sisipBadgeAnak(dasar, 'notifikasi', 'notifikasi-butuh-approval', 4)
    const kids = hasil.flatMap((g) => g.items).find((i) => i.key === 'notifikasi')?.children ?? []
    expect(kids.map((c) => [c.key, c.badge])).toEqual([
      ['notifikasi-butuh-approval', 4],
      ['notifikasi-histori-approval', undefined],
    ])
    for (const nol of [0, -1, null, undefined, Number.NaN]) {
      const k = sisipBadgeAnak(hasil, 'notifikasi', 'notifikasi-butuh-approval', nol).flatMap((g) => g.items).find((i) => i.key === 'notifikasi')?.children ?? []
      expect(k[0]).not.toHaveProperty('badge')
    }
    expect(dasar.flatMap((g) => g.items).find((i) => i.key === 'notifikasi')?.children?.[0]).not.toHaveProperty('badge')
  })

  it('item/submenu yang tidak ada → groups apa adanya', () => {
    const dasar = buildNav(Role.SUPER_ADMIN)
    expect(sisipBadgeAnak(dasar, 'tidak-ada', 'x', 3)).toEqual(dasar)
  })
})

async function pasang(path = '/notifikasi/butuh-approval') {
  const groups = sisipBadgeAnak(sisipBadgeMenu(buildNav(Role.SUPER_ADMIN), 'notifikasi', 7), 'notifikasi', 'notifikasi-butuh-approval', 5)
  const router = createShellRouter()
  await router.push(path)
  const w = mount(AppSidebar, { props: { groups, collapsed: false, mobileOpen: false, userName: 'Uji', userSubtitle: 'SA' }, global: { plugins: [router] }, attachTo: document.body })
  await flushPromises()
  return w
}

describe('AppSidebar — badge submenu & induk Notifikasi (CR-240)', () => {
  it('submenu Butuh Approval: angka + aria-label "…, n perlu perhatian"; submenu lain tanpa badge', async () => {
    const w = await pasang()
    const badge = w.get('[data-testid="nav-notifikasi-butuh-approval-badge"]')
    expect(badge.text()).toBe('5')
    expect(w.get('[data-testid="nav-notifikasi-butuh-approval"]').attributes('aria-label')).toBe('Butuh Approval, 5 perlu perhatian')
    expect(w.find('[data-testid="nav-notifikasi-histori-approval-badge"]').exists()).toBe(false)
    expect(w.get('[data-testid="nav-notifikasi-histori-approval"]').attributes('aria-label')).toBeUndefined()
  })

  it('induk Notifikasi memuat angka total lonceng + aria-label; submenu aktif cocok-terpanjang', async () => {
    const w = await pasang()
    expect(w.get('[data-testid="nav-notifikasi-badge"]').text()).toBe('7')
    expect(w.get('[data-testid="nav-notifikasi"]').attributes('aria-label')).toBe('Notifikasi, 7 perlu perhatian')
    expect(w.get('[data-testid="nav-notifikasi-butuh-approval"]').attributes('aria-current')).toBe('page')
    expect(w.get('[data-testid="nav-notifikasi-histori-approval"]').attributes('aria-current')).toBeUndefined()
  })

  it('submenu terbuka otomatis pada halaman anak (Histori Approval aktif, Butuh tidak)', async () => {
    const w = await pasang('/notifikasi/histori-approval')
    expect(w.get('[data-testid="nav-notifikasi-histori-approval"]').attributes('aria-current')).toBe('page')
    expect(w.get('[data-testid="nav-notifikasi-butuh-approval"]').attributes('aria-current')).toBeUndefined()
  })
})
