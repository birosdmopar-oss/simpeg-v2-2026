/**
 * Router NYATA — Detail Pengajuan pegawai (CR-242 R1 F-5): `/notifikasi/pengajuan/:jenis/:id` hanya role 2/6/7
 * (`NOTIFIKASI_PENGAJUAN_ROLES`, sama dengan filter route backend `notifikasi/pengajuan*`); role lain → /403. Guard FE hanya
 * UX; backend yang menegakkan (ADR-024).
 */
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn(), changePassword: vi.fn(), forgotPassword: vi.fn(), resetPassword: vi.fn() },
}))

import { authService } from '@/features/auth/services/auth.service'
import { Role, type RoleCode, type User } from '@/features/auth/types'
import { NOTIFIKASI_PENGAJUAN_ROLES } from '@/features/notifikasi/roles'

import router from '../index'

function loginAs(role: RoleCode): void {
  vi.mocked(authService.me).mockResolvedValue({
    user: { username: 'u', user_level: role, nip: '199001012015011001' } as User,
    claims: { role, id_unit: null, id_satker: null, exp: null },
  })
}

beforeEach(async () => {
  setActivePinia(createPinia())
  vi.mocked(authService.me).mockReset()
  await router.replace('/login')
})

describe('router — Detail Pengajuan (CR-242)', () => {
  it('nama, judul, dan meta.roles = [2, 6, 7]', () => {
    const r = router.resolve('/notifikasi/pengajuan/seminar/1')
    expect(r.name).toBe('notifikasi-detail-pengajuan')
    expect(r.meta.title).toBe('Detail Pengajuan')
    expect(r.meta.roles).toEqual(NOTIFIKASI_PENGAJUAN_ROLES)
    expect(NOTIFIKASI_PENGAJUAN_ROLES).toEqual([Role.PEGAWAI, Role.PTT, Role.PPPK])
  })

  it.each([Role.SUPER_ADMIN, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1, Role.MENTERI, Role.PIMPINAN])('role %i → /403', async (role) => {
    loginAs(role)
    await router.push('/notifikasi/pengajuan/seminar/1')
    expect(router.currentRoute.value.name).toBe('forbidden')
  })

  it.each([Role.PEGAWAI, Role.PTT, Role.PPPK])('role %i → Detail Pengajuan', async (role) => {
    loginAs(role)
    await router.push('/notifikasi/pengajuan/seminar/1')
    expect(router.currentRoute.value.name).toBe('notifikasi-detail-pengajuan')
    expect(router.currentRoute.value.params).toEqual({ jenis: 'seminar', id: '1' })
  })
})
