/**
 * Router NYATA — halaman laporan & halaman cetak (CR-225 R1): guard `beforeEach` memakai `meta.roles` (LAPORAN_ROLES =
 * 1, 3, 4, 5, 8). Role pegawai (2/6/7) ditolak ke /403 di rute cetak maupun laporan; rute cetak hanya untuk 8 jenis
 * ber-cetak. Guard FE hanya UX; backend tetap menegakkan role + lingkup.
 */
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn(), changePassword: vi.fn(), forgotPassword: vi.fn(), resetPassword: vi.fn() },
}))

import { authService } from '@/features/auth/services/auth.service'
import { Role, type RoleCode, type User } from '@/features/auth/types'
import { LAPORAN_ROLES } from '@/features/laporan/types'

import router from '../index'

function login(role: RoleCode): void {
  vi.mocked(authService.me).mockResolvedValue({
    user: { username: 'uji', user_level: role, nip: null } as User,
    claims: { role, id_unit: null, id_satker: null, exp: null },
  })
}

beforeEach(async () => {
  setActivePinia(createPinia())
  vi.mocked(authService.me).mockReset()
  await router.replace('/login')
})

describe('router — /laporan/:tipe/cetak (CR-225)', () => {
  it.each(Object.values(Role))('role %i membuka /laporan/eselon/cetak → halaman cetak atau /403', async (role) => {
    login(role)
    await router.push('/laporan/eselon/cetak?lingkup=satker&id=31')
    expect(router.currentRoute.value.name).toBe(LAPORAN_ROLES.includes(role) ? 'laporan-cetak' : 'forbidden')
  })

  it('role 2 (pegawai) ditolak di rute cetak lewat guard beforeEach', async () => {
    login(Role.PEGAWAI)
    await router.push('/laporan/kinerja/cetak')
    expect(router.currentRoute.value.name).toBe('forbidden')
  })

  it('Golongan/Usia/Fungsional tidak punya rute cetak (tidak jatuh ke laporan-cetak)', async () => {
    login(Role.SUPER_ADMIN)
    for (const t of ['golongan', 'usia', 'fungsional']) {
      await router.push(`/laporan/${t}/cetak`)
      expect(router.currentRoute.value.name, t).not.toBe('laporan-cetak')
    }
  })
})
