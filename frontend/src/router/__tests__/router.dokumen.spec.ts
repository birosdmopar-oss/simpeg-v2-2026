/**
 * Router NYATA — Dokumen F-09 per jenis (CR-223; putusan Horii 03-12 + 08-12 opsi (a); legacy `controllers/hr/Document.php`
 * userAuth): DUK/Nominatif/Baperjakat = role 1, 4, 5, 8; Proyeksi Pensiun = 1, 3, 4, 5, 8. Role tanpa hak → /403, termasuk
 * saat hanya `:jenis` yang berganti di halaman yang sama. Guard FE hanya UX; backend yang menegakkan (DokumenService).
 */
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/features/auth/services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn(), changePassword: vi.fn(), forgotPassword: vi.fn(), resetPassword: vi.fn() },
}))

import { authService } from '@/features/auth/services/auth.service'
import { Role, type RoleCode, type User } from '@/features/auth/types'
import { DOKUMEN_JENIS, DOKUMEN_ROLES_JENIS, type DokumenJenis } from '@/features/dokumen/types'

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

const HARAP: Record<DokumenJenis, readonly number[]> = {
  duk: [1, 4, 5, 8],
  nominatif: [1, 4, 5, 8],
  pensiun: [1, 3, 4, 5, 8],
  baperjakat: [1, 4, 5, 8],
  // CR-227 (= ROLE_PER_JENIS CR-226; legacy Document.php :60/:108/:132/:180/:204).
  kp: [1, 3, 4, 5, 8],
  kgb: [1, 3, 4, 5, 8],
  'tanda-jasa': [1, 3, 4, 5, 8],
  'alamat-struktural': [1, 4, 5, 8],
  'ulang-tahun': [1, 3, 4, 5, 8],
}

describe('router — /dokumen/:jenis per role (CR-223)', () => {
  it('peta role per jenis sama dengan legacy (dan DokumenService::ROLE_PER_JENIS)', () => {
    expect(DOKUMEN_ROLES_JENIS).toEqual(HARAP)
    expect(router.resolve('/dokumen/duk').meta.rolesParam?.param).toBe('jenis')
  })

  const kasus = Object.values(Role).flatMap((role) => DOKUMEN_JENIS.map((jenis) => [role, jenis] as const))

  it.each(kasus)('role %i membuka /dokumen/%s → halaman atau /403', async (role, jenis) => {
    login(role)
    await router.push(`/dokumen/${jenis}`)
    expect(router.currentRoute.value.name).toBe(HARAP[jenis].includes(role) ? 'dokumen' : 'forbidden')
  })

  it('Admin Satker: pindah :jenis dari Pensiun ke DUK di halaman yang sama → /403', async () => {
    login(Role.ADMIN_SATKER)
    await router.push('/dokumen/pensiun')
    expect(router.currentRoute.value.name).toBe('dokumen')
    await router.push('/dokumen/duk')
    expect(router.currentRoute.value.name).toBe('forbidden')
  })
})
