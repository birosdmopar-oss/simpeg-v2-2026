/**
 * CR-204 (permintaan Horii 02-12): di antara menu yang terlihat, hanya menu dengan path cocok-terpanjang yang aktif
 * (`aria-current="page"`). Sebelumnya pencocokan prefiks membuat "Presensi Saya" (/presensi) ikut aktif di
 * /presensi/slip-gaji. Halaman turunan tanpa menu sendiri tetap mengaktifkan induknya (/pegawai/<nip> → Daftar Pegawai).
 * Menu memakai `buildNav` nyata per peran; NIP fiktif.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { FileText } from 'lucide-vue-next'
import { afterEach, beforeEach, describe, expect, it } from 'vitest'

import { Role, type RoleCode } from '@/features/auth/types'

import AppSidebar from '../AppSidebar.vue'
import { buildNav, type NavGroup } from '../nav.config'
import { resetKeadaanSidebar } from '../sidebarState'
import { createShellRouter } from './shellTestUtils'

enableAutoUnmount(afterEach)
beforeEach(() => resetKeadaanSidebar())

const NIP_SAYA = '199001012020011001'
const NIP_LAIN = '198502022010012002'

async function pasang(path: string, groups: NavGroup[], tambahRute?: (r: ReturnType<typeof createShellRouter>) => void) {
  const router = createShellRouter()
  tambahRute?.(router)
  await router.push(path)
  const w = mount(AppSidebar, {
    props: { groups, collapsed: false, mobileOpen: false, userName: 'Uji', userSubtitle: 'Pegawai' },
    global: { plugins: [router] },
    attachTo: document.body,
  })
  await flushPromises()
  return w
}

const aktif = (w: Awaited<ReturnType<typeof pasang>>) => w.findAll('[aria-current="page"]').map((a) => a.text().trim())
const nav = (role: RoleCode, nip: string | null = null) => buildNav(role, undefined, nip)

describe('AppSidebar — hanya satu menu aktif, cocok-terpanjang (CR-204)', () => {
  it.each([
    ['/presensi/slip-gaji', 'Slip Gaji'],
    ['/presensi', 'Presensi Saya'],
  ])('peran pegawai di %s → hanya "%s" yang aktif', async (path, label) => {
    const w = await pasang(path, nav(Role.PEGAWAI, NIP_SAYA))
    expect(aktif(w)).toEqual([label])
  })

  it('/presensi/slip-gaji/kelola (admin) → hanya "Kelola Slip Gaji"', async () => {
    const w = await pasang('/presensi/slip-gaji/kelola', nav(Role.SUPER_ADMIN))
    expect(aktif(w)).toEqual(['Kelola Slip Gaji'])
  })

  it('/pegawai/<nip> tanpa menu sendiri tetap mengaktifkan "Daftar Pegawai"', async () => {
    const w = await pasang(`/pegawai/${NIP_LAIN}`, nav(Role.SUPER_ADMIN))
    expect(aktif(w)).toEqual(['Daftar Pegawai'])
  })

  it('menu Slip Gaji dan Kelola Slip Gaji sama-sama terlihat → /presensi/slip-gaji/kelola hanya Kelola, induk submenu tetap terbuka & tersorot', async () => {
    const groups: NavGroup[] = [
      {
        key: 'utama',
        title: 'Utama',
        items: [
          {
            key: 'presensi',
            label: 'Presensi',
            icon: FileText,
            phase: 1,
            children: [
              { key: 'presensi-saya', label: 'Presensi Saya', to: '/presensi' },
              { key: 'presensi-slip-gaji', label: 'Slip Gaji', to: '/presensi/slip-gaji' },
              { key: 'presensi-slip-gaji-kelola', label: 'Kelola Slip Gaji', to: '/presensi/slip-gaji/kelola' },
            ],
          },
        ],
      },
    ]
    const w = await pasang('/presensi/slip-gaji/kelola', groups)
    expect(aktif(w)).toEqual(['Kelola Slip Gaji'])
    const induk = w.get('[data-testid="nav-presensi"]')
    expect(induk.attributes('aria-expanded')).toBe('true')
    expect(induk.classes()).toContain('text-brand-primary')
  })

  it('CR-204 review: PEGAWAI di /pegawai/<nip sendiri> → hanya "Kelola Data"', async () => {
    const w = await pasang(`/pegawai/${NIP_SAYA}`, nav(Role.PEGAWAI, NIP_SAYA))
    expect(aktif(w)).toEqual(['Kelola Data'])
  })
})

describe('AppSidebar — penanda meta.menuAktif (CR-205)', () => {
  const ruteRekapIl = (r: ReturnType<typeof createShellRouter>) =>
    r.addRoute({ path: '/presensi/tukin/rekap-il', name: 'presensi-rekap-tukin-il', component: { render: () => null }, meta: { menuAktif: '/presensi/tukin/rekap' } })

  it('/presensi/tukin/rekap-il (Super Admin) → hanya "Rekap Tukin", bukan "Laporan Tukin"', async () => {
    const w = await pasang('/presensi/tukin/rekap-il', nav(Role.SUPER_ADMIN), ruteRekapIl)
    expect(aktif(w)).toEqual(['Rekap Tukin'])
  })

  it('menu penanda tidak terlihat untuk peran ini → kembali ke cocok-terpanjang', async () => {
    const tanpaRekap: NavGroup[] = [
      {
        key: 'utama',
        title: 'Utama',
        items: [
          {
            key: 'presensi',
            label: 'Presensi',
            icon: FileText,
            phase: 1,
            children: [{ key: 'presensi-tukin', label: 'Laporan Tukin', to: '/presensi/tukin' }],
          },
        ],
      },
    ]
    const w = await pasang('/presensi/tukin/rekap-il', tanpaRekap, ruteRekapIl)
    expect(aktif(w)).toEqual(['Laporan Tukin'])
  })

  it('rute nyata rekap-il memakai penanda ke path menu Rekap Tukin di nav.config', async () => {
    const { presensiRoutes } = await import('@/features/presensi/routes.presensi')
    const rute = presensiRoutes.find((r) => r.path === '/presensi/tukin/rekap-il')
    const menu = buildNav(Role.SUPER_ADMIN).flatMap((g) => g.items.flatMap((i) => i.children ?? [])).find((c) => c.key === 'presensi-rekap-tukin')
    expect(rute?.meta?.menuAktif).toBe(menu?.to)
  })
})

describe('AppSidebar — penanda daftar prioritas (CR-206 D2)', () => {
  const ruteTukinNip = async (r: ReturnType<typeof createShellRouter>) => {
    const { presensiRoutes } = await import('@/features/presensi/routes.presensi')
    const POLA = '/presensi/tukin/:nip(\\d+)'
    const asli = presensiRoutes.find((x) => x.path === POLA)
    r.addRoute({ path: POLA, name: 'presensi-tukin-pegawai', component: { render: () => null }, meta: asli?.meta })
  }
  async function pasangTukin(role: RoleCode) {
    const router = createShellRouter()
    await ruteTukinNip(router)
    await router.push(`/presensi/tukin/${NIP_SAYA}`)
    const w = mount(AppSidebar, {
      props: { groups: nav(role, NIP_SAYA), collapsed: false, mobileOpen: false, userName: 'Uji', userSubtitle: 'Uji' },
      global: { plugins: [router] },
      attachTo: document.body,
    })
    await flushPromises()
    return w
  }

  it.each([
    [Role.SUPER_ADMIN, 'Laporan Tukin'],
    [Role.ADMIN_SATKER, 'Laporan Tukin'],
    [Role.PEGAWAI, 'Laporan Tukin Saya'],
    [Role.PTT, 'Laporan Tukin Saya'],
    [Role.PPPK, 'Laporan Tukin Saya'],
  ])('/presensi/tukin/<nip> peran %i → hanya "%s"', async (role, label) => {
    expect(aktif(await pasangTukin(role))).toEqual([label])
  })

  it('setiap entri meta.menuAktif di semua rute aplikasi = path menu yang ada di nav.config (tidak terabaikan diam-diam)', async () => {
    const { default: router } = await import('@/router')
    const pathMenu = new Set(
      Object.values(Role).flatMap((role) =>
        buildNav(role, 99, NIP_SAYA).flatMap((g) =>
          g.items.flatMap((i) => [i.to, ...(i.children ?? []).map((c) => c.to)]).filter((t) => t !== undefined).map((t) => router.resolve(t).path),
        ),
      ),
    )
    const penanda = router.getRoutes().flatMap((r) => {
      const m = r.meta.menuAktif
      return m === undefined ? [] : Array.isArray(m) ? m : [m]
    })
    expect(penanda.length).toBeGreaterThanOrEqual(3)
    for (const p of penanda) expect(pathMenu, p).toContain(router.resolve(p).path)
  })
})
