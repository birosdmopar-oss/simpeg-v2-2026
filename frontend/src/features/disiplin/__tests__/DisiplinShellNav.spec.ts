/**
 * MAKE-505 AC-D04.1 pada shell asli (`RedesignShell` + `buildNav` asli): menu "Disiplin Terintegrasi" hanya tampil untuk
 * peran petugas aktif dari `GET disiplin/saya` (badge Tugas Saya = `jumlah_tugas`); tanpa penugasan / galat = tidak tampil;
 * role bukan petugas tidak memanggil `disiplin/saya`.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const jaringan = vi.hoisted(() => ({ panggilan: [] as string[], saya: null as unknown }))
vi.mock('@/lib/axios', async (asli) => {
  const a = await asli<typeof import('@/lib/axios')>()
  return {
    ...a,
    api: a.createApiClient({
      adapter: async (config) => {
        const kunci = `${String(config.method)} ${config.url ?? ''}`
        jaringan.panggilan.push(kunci)
        if (kunci === 'get /disiplin/saya' && jaringan.saya) return { status: 200, statusText: 'OK', headers: {}, config, data: { status: 'success', data: jaringan.saya } }
        throw new Error(`request ditolak di test ini: ${kunci}`)
      },
    }),
  }
})
vi.mock('@/features/notifikasi', async (asli) => ({ ...(await asli<typeof import('@/features/notifikasi')>()), FASE_LONCENG: 99 }))

import { Role, type RoleCode } from '@/features/auth/types'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { STUB_HOST_SHELL } from '@/shared/layouts/__tests__/shellJaringan'
import { resetShellGlobal } from '@/shared/layouts/__tests__/shellReset'
import { createShellRouter, loginAs } from '@/shared/layouts/__tests__/shellTestUtils'

async function mountShell(role: RoleCode) {
  loginAs(role)
  const router = createShellRouter()
  for (const name of ['disiplin-tugas', 'disiplin-kasus', 'disiplin-registrasi', 'disiplin-beranda', 'disiplin-keputusan', 'disiplin-koreksi-data']) {
    router.addRoute({ path: `/${name}`, name, component: { render: () => null } })
  }
  await router.push('/')
  await router.isReady()
  const w = mount(RedesignShell, { slots: { default: '<p>isi</p>' }, global: { plugins: [router], stubs: STUB_HOST_SHELL }, attachTo: document.body })
  await flushPromises()
  return w
}

const menuDisiplin = () =>
  [...document.body.querySelectorAll<HTMLAnchorElement>('[data-testid="app-sidebar"] a')]
    .map((a) => a.textContent?.replace(/\s+/g, ' ').trim() ?? '')
    .filter((t) => /Tugas Saya|Daftar Kasus|Registrasi Temuan/.test(t))

beforeEach(() => {
  jaringan.panggilan = []
  jaringan.saya = null
})
afterEach(() => {
  resetShellGlobal()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('AC-D04.1 menu Disiplin pada shell', () => {
  it('PIC aktif: Tugas Saya (badge jumlah tugas), Daftar Kasus, Registrasi Temuan', async () => {
    jaringan.saya = { peran: ['pic'], menu_petugas: true, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 3 }
    await mountShell(Role.PEGAWAI)
    expect(jaringan.panggilan).toContain('get /disiplin/saya')
    const menu = menuDisiplin()
    expect(menu).toHaveLength(3)
    expect(menu[0]).toContain('Tugas Saya')
    expect(menu[0]).toContain('3')
  })

  it('akun role 2 tanpa penugasan: menu Disiplin tidak tampil', async () => {
    jaringan.saya = { peran: [], menu_petugas: false, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 0 }
    await mountShell(Role.PEGAWAI)
    expect(menuDisiplin()).toEqual([])
  })

  it('GET saya gagal (403 / jaringan): fail-closed tanpa menu', async () => {
    await mountShell(Role.PEGAWAI)
    expect(jaringan.panggilan).toContain('get /disiplin/saya')
    expect(menuDisiplin()).toEqual([])
  })

  it('MAKE-509: pegawai PPPK (role 7) tanpa peran petugas melihat Beranda, Keputusan Saya, Koreksi Data', async () => {
    jaringan.saya = { peran: [], menu_petugas: false, menu_pegawai: true, menu_pengaturan: false, jumlah_tugas: 0 }
    await mountShell(Role.PPPK)
    expect(jaringan.panggilan).toContain('get /disiplin/saya')
    const grup = [...document.body.querySelectorAll<HTMLAnchorElement>('[data-testid="app-sidebar"] a')].map((a) => a.textContent?.replace(/\s+/g, ' ').trim() ?? '')
    expect(grup.filter((t) => /Keputusan Saya|Koreksi Data/.test(t))).toEqual(['Keputusan Saya', 'Koreksi Data'])
    expect(menuDisiplin()).toEqual([])
  })

  it('role bukan akun petugas (admin) tidak memanggil disiplin/saya', async () => {
    await mountShell(Role.SUPER_ADMIN)
    expect(jaringan.panggilan).not.toContain('get /disiplin/saya')
    expect(menuDisiplin()).toEqual([])
  })
})
