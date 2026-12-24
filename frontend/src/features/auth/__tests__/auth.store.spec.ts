/**
 * A-11 — store sesi: fetchCurrentUser, login, logout, canManageUsers (menu role 1 & 3, A-12).
 */
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope, type EffectScope } from 'vue'

import { AxiosError } from 'axios'

vi.mock('../services/auth.service', () => ({
  authService: { me: vi.fn(), login: vi.fn(), logout: vi.fn(), changePassword: vi.fn() },
}))

vi.mock('@/features/integrasi/composables/notifikasiPush', () => ({ lepasTokenPush: vi.fn().mockResolvedValue(undefined), daftarkanTokenPush: vi.fn().mockResolvedValue(true) }))

vi.mock('@/features/notifikasi/services/notifikasi.service', () => ({ notifikasiService: { ringkasan: vi.fn() } }))

import { ambilFolderArsip, kosongkanFolderArsip, simpanFolderArsip } from '@/features/kepegawaian/arsip.cache'
import { catatObjectUrlArsip } from '@/features/kepegawaian/arsip.popup'
import type { ArsipFolderResponse } from '@/features/kepegawaian/arsip.types'

import { daftarkanTokenPush } from '@/features/integrasi/composables/notifikasiPush'
import { notifikasiService } from '@/features/notifikasi/services/notifikasi.service'
import { resetRingkasanNotifikasi, totalRingkasan, useRingkasanNotifikasi } from '@/features/notifikasi/composables/useRingkasanNotifikasi'
import { keadaanSidebar, resetKeadaanSidebar } from '@/shared/layouts/sidebarState'
import { simpanSementara } from '@/shared/services/masterOptionsCache'

import { authService } from '../services/auth.service'
import { useAuthStore } from '../stores/auth.store'
import { Role, type User } from '../types'

const user = (level: User['user_level']): User => ({
  id_pengguna: 1,
  nip: '198501012010011001',
  username: '198501012010011001',
  name: null,
  email: null,
  user_level: level,
  id_unit: 'U01',
  id_satker: 'S01',
  status: '1',
  last_login_at: null,
  created_at: null,
  updated_at: null,
})

function apiError(status: number) {
  const err = new AxiosError('x')
  return { status, message: 'Unauthorized', errors: null, isNetworkError: false, original: err }
}

describe('useAuthStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(authService.me).mockReset()
    vi.mocked(authService.login).mockReset()
    vi.mocked(authService.logout).mockReset()
    vi.mocked(authService.changePassword).mockReset()
  })

  it('fetchCurrentUser: 401 → guest, tidak melempar', async () => {
    vi.mocked(authService.me).mockRejectedValue(apiError(401))
    const store = useAuthStore()

    await expect(store.fetchCurrentUser()).resolves.toBe(false)
    expect(store.status).toBe('guest')
    expect(store.isAuthenticated).toBe(false)
    // Panggilan berikutnya tidak hit API lagi (status sudah diketahui).
    await store.fetchCurrentUser()
    expect(authService.me).toHaveBeenCalledTimes(1)
  })

  it('fetchCurrentUser: sukses → authenticated dan hanya sekali hit API', async () => {
    vi.mocked(authService.me).mockResolvedValue({ user: user(Role.ADMIN_SATKER), claims: { role: 3, id_unit: 'U01', id_satker: 'S01', exp: 1 } })
    const store = useAuthStore()

    await expect(store.fetchCurrentUser()).resolves.toBe(true)
    await store.fetchCurrentUser()
    expect(authService.me).toHaveBeenCalledTimes(1)
    expect(store.role).toBe(3)
    expect(store.canManageUsers).toBe(true)
  })

  it.each([
    [Role.SUPER_ADMIN, true],
    [Role.PEGAWAI, false],
    [Role.ADMIN_SATKER, true],
    [Role.ADMIN_VIEW_ESELON1, false],
    [Role.MENTERI, false],
    [Role.PTT, false],
    [Role.PPPK, false],
    [Role.PIMPINAN, false],
  ])('canManageUsers role %i → %s (menu Manajemen Akun hanya role 1 & 3)', (role, expected) => {
    const store = useAuthStore()
    store.setSession(user(role))
    expect(store.canManageUsers).toBe(expected)
  })

  it.each(Object.values(Role).map((role) => [role, role === Role.SUPER_ADMIN] as const))(
    'canManageMasterData role %i → %s (menu Master Data hanya role 1, Modul G)',
    (role, expected) => {
      const store = useAuthStore()
      store.setSession(user(role))
      expect(store.canManageMasterData).toBe(expected)
    },
  )

  it('login menyimpan user & claims; logout gagal (500) mempertahankan sesi, 401 mengosongkannya (CR-360)', async () => {
    vi.mocked(authService.login).mockResolvedValue({ user: user(Role.PEGAWAI), access_token: 't', access_expires_at: 99, refresh_expires_at: 100 })
    vi.mocked(authService.logout).mockRejectedValue(apiError(500))
    const store = useAuthStore()

    await store.login({ username: 'u', password: 'p', captcha_token: 'c' })
    expect(store.isAuthenticated).toBe(true)
    expect(store.claims?.role).toBe(2)

    await expect(store.logout()).rejects.toBeTruthy()
    expect(store.isAuthenticated).toBe(true)
    // CR-379 (O-57): perangkat didaftarkan lagi karena pengguna tetap masuk.
    expect(daftarkanTokenPush).toHaveBeenCalledTimes(1)

    vi.mocked(authService.logout).mockRejectedValue(apiError(401))
    await store.logout()
    expect(store.status).toBe('guest')
    expect(store.user).toBeNull()
    expect(daftarkanTokenPush).toHaveBeenCalledTimes(1)
  })

  it('changePassword sukses: sesi lokal dikosongkan TANPA memanggil /auth/logout (ISSUE-006)', async () => {
    vi.mocked(authService.changePassword).mockResolvedValue(undefined)
    const store = useAuthStore()
    store.setSession(user(Role.PEGAWAI))
    const payload = { old_password: 'Lama1234', new_password: 'Baru12345', new_password_confirmation: 'Baru12345' }

    await store.changePassword(payload)

    expect(authService.changePassword).toHaveBeenCalledWith(payload)
    expect(authService.logout).not.toHaveBeenCalled()
    expect(store.status).toBe('guest')
    expect(store.user).toBeNull()
    expect(store.isAuthenticated).toBe(false)
  })

  it('changePassword gagal (422): sesi tetap utuh dan error diteruskan', async () => {
    vi.mocked(authService.changePassword).mockRejectedValue(apiError(422))
    const store = useAuthStore()
    store.setSession(user(Role.PEGAWAI))

    await expect(store.changePassword({ old_password: 'x', new_password: 'Baru12345', new_password_confirmation: 'Baru12345' })).rejects.toBeTruthy()
    expect(store.isAuthenticated).toBe(true)
  })
})

describe('useAuthStore — cache folder Arsip terikat sesi (MAKE-096)', () => {
  const dataArsip = { pegawai: { nip: 'x', nama: 'Uji', glr_depan: null, glr_belakang: null }, folder: [], total: 0 } as unknown as ArsipFolderResponse

  beforeEach(() => {
    setActivePinia(createPinia())
    kosongkanFolderArsip()
    vi.mocked(authService.login).mockReset()
    vi.mocked(authService.logout).mockReset()
  })

  it('clearSession mengosongkan cache folder Arsip', () => {
    const store = useAuthStore()
    simpanFolderArsip('nip-uji', dataArsip)
    store.clearSession()
    expect(ambilFolderArsip('nip-uji')).toBeNull()
  })

  it('login akun lain mengosongkan cache folder Arsip', async () => {
    vi.mocked(authService.login).mockResolvedValue({ user: user(Role.ADMIN_SATKER), access_expires_at: 1 } as never)
    const store = useAuthStore()
    simpanFolderArsip('nip-uji', dataArsip)
    await store.login({ username: 'u', password: 'p' } as never)
    expect(ambilFolderArsip('nip-uji')).toBeNull()
  })

  it('clearSession mencabut object URL popup Arsip (logout)', () => {
    const cabut = vi.fn()
    Object.defineProperty(URL, 'revokeObjectURL', { value: cabut, configurable: true, writable: true })
    catatObjectUrlArsip('blob:uji/logout', { closed: false } as unknown as Window)
    useAuthStore().clearSession()
    expect(cabut).toHaveBeenCalledWith('blob:uji/logout')
  })
})

describe('useAuthStore — keadaan sidebar per sesi (CR-200 R1 P2)', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    resetKeadaanSidebar()
    vi.mocked(authService.me).mockReset()
    vi.mocked(authService.logout).mockReset()
  })

  it('logout mereset posisi gulir menu dan submenu terbuka', async () => {
    vi.mocked(authService.logout).mockResolvedValue(undefined)
    const store = useAuthStore()
    store.setSession(user(Role.PEGAWAI))
    keadaanSidebar.gulirNav = 500
    keadaanSidebar.submenuTerbuka = new Set(['layanan'])
    await store.logout()
    expect(keadaanSidebar.gulirNav).toBe(0)
    expect(keadaanSidebar.submenuTerbuka.size).toBe(0)
  })

  it('sesi habis (fetchCurrentUser 401) juga mereset keadaan sidebar', async () => {
    vi.mocked(authService.me).mockRejectedValue(apiError(401))
    const store = useAuthStore()
    keadaanSidebar.gulirNav = 300
    keadaanSidebar.submenuTerbuka = new Set(['presensi'])
    await store.fetchCurrentUser()
    expect(store.status).toBe('guest')
    expect(keadaanSidebar.gulirNav).toBe(0)
    expect(keadaanSidebar.submenuTerbuka.size).toBe(0)
  })
})

describe('useAuthStore — data sesi dibersihkan di semua jalur (CR-325)', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(authService.me).mockReset()
    vi.mocked(authService.login).mockReset()
    vi.mocked(authService.logout).mockReset()
    vi.mocked(authService.changePassword).mockReset()
    resetRingkasanNotifikasi()
  })

  let scope: EffectScope
  let ringkasanA: ReturnType<typeof useRingkasanNotifikasi>['ringkasan']

  /** Isi cache opsi/konten per sesi dan angka lonceng "akun A". */
  async function isiDataAkunA(): Promise<void> {
    await simpanSementara('uji:cr325', async () => ['milik-A'])
    vi.mocked(notifikasiService.ringkasan).mockResolvedValue({ notifikasi_belum_dibaca: 3, butuh_approval: 4, akses_approval: true, berita_belum_dibaca: 0, tiket_belum_dibaca: null, diperbarui_at: 'x' } as never)
    scope = effectScope()
    scope.run(() => {
      ringkasanA = useRingkasanNotifikasi().ringkasan
    })
    await vi.waitFor(() => expect(totalRingkasan(ringkasanA.value as never)).toBe(7))
  }

  async function adaSimpananAkunA(): Promise<boolean> {
    const baru = vi.fn(async () => ['milik-B'])
    const hasil = await simpanSementara('uji:cr325', baru)
    return hasil[0] === 'milik-A'
  }

  const JALUR: Array<[string, (store: ReturnType<typeof useAuthStore>) => Promise<void>]> = [
    [
      'sesi habis (refresh/me gagal 401)',
      async (store) => {
        vi.mocked(authService.me).mockRejectedValue(apiError(401))
        await store.fetchCurrentUser()
      },
    ],
    [
      'Keluar',
      async (store) => {
        vi.mocked(authService.logout).mockResolvedValue(undefined)
        await store.logout()
      },
    ],
    [
      'ganti password',
      async (store) => {
        vi.mocked(authService.changePassword).mockResolvedValue(undefined)
        await store.changePassword({} as never)
      },
    ],
  ]

  for (const [nama, jalan] of JALUR) {
    it(`${nama}: cache per sesi kosong dan angka lonceng akun sebelumnya hilang`, async () => {
      await isiDataAkunA()
      expect(await adaSimpananAkunA()).toBe(true)

      await jalan(useAuthStore())

      expect(await adaSimpananAkunA()).toBe(false)
      expect(totalRingkasan(ringkasanA.value as never)).toBe(0)
      scope.stop()
    })
  }

  it('login akun B sesudah sesi A habis di tab yang sama: opsi dimuat ulang, bukan milik A', async () => {
    await isiDataAkunA()
    vi.mocked(authService.me).mockRejectedValue(apiError(401))
    vi.mocked(authService.login).mockResolvedValue({ user: user(Role.PEGAWAI), access_expires_at: 1 } as never)
    const store = useAuthStore()
    await store.fetchCurrentUser()
    await store.login({ username: 'b', password: 'p' } as never)

    const dimuat = vi.fn(async () => ['milik-B'])
    expect(await simpanSementara('uji:cr325', dimuat)).toEqual(['milik-B'])
    expect(dimuat).toHaveBeenCalledTimes(1)
    expect(totalRingkasan(ringkasanA.value as never)).toBe(0)
    scope.stop()
  })
})
