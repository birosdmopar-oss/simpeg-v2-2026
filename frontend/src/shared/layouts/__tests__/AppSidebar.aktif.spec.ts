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

async function pasang(path: string, groups: NavGroup[]) {
  const router = createShellRouter()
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
})
