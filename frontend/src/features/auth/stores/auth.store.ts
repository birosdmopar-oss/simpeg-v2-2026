/**
 * Store sesi pengguna (A-11) — Pinia, satu store per domain (ADR-021).
 * State auth hilang saat refresh browser (token di cookie httpOnly), maka route guard memanggil
 * fetchCurrentUser() saat pertama kali diperlukan (ADR-024). Role di FE hanya untuk UX; otorisasi
 * sesungguhnya di RoleFilter backend.
 */
import { terapkanBatasUnggah } from '@/shared/batasUnggah'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'

import { kosongkanCacheUlangTahun } from '@/features/dashboard/services/beranda.service'
import { resetDisiplin } from '@/features/disiplin/stores/disiplin'
import { resetChatbot } from '@/features/halo-simpeg/chatbot/stores/percakapan'
import { resetHaloSimpeg } from '@/features/halo-simpeg/stores/haloSimpeg'
import { pulihkanTokenPush, lepasTokenPush } from '@/features/integrasi/composables/notifikasiPush'
import { resetRingkasanNotifikasi } from '@/features/notifikasi/composables/useRingkasanNotifikasi'
import { resetPengingatCuti } from '@/features/layanan/composables/pengingatCuti'
import { kosongkanFolderArsip } from '@/features/kepegawaian/arsip.cache'
import { cabutObjectUrlArsip } from '@/features/kepegawaian/arsip.popup'
import { resetSesiKonten } from '@/features/konten/sesi'
import { isApiError, REFRESH_PATH } from '@/lib/axios'
import { resetKeadaanSidebar } from '@/shared/layouts/sidebarState'
import { lupakanSemuaSimpanan } from '@/shared/services/masterOptionsCache'

import { authService } from '../services/auth.service'
import {
  type ChangePasswordPayload,
  type LoginPayload,
  Role,
  type RoleCode,
  type SessionClaims,
  type User,
  USER_MANAGEMENT_ROLES,
} from '../types'

export type AuthStatus = 'unknown' | 'loading' | 'authenticated' | 'guest'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const claims = ref<SessionClaims | null>(null)
  const status = ref<AuthStatus>('unknown')

  const isAuthenticated = computed(() => status.value === 'authenticated' && user.value !== null)
  const role = computed<RoleCode | null>(() => user.value?.user_level ?? null)
  const canManageUsers = computed(
    () => role.value !== null && (USER_MANAGEMENT_ROLES as readonly number[]).includes(role.value),
  )
  /** Menu Master Data (Modul G) — role 1 saja. */
  const canManageMasterData = computed(() => role.value === Role.SUPER_ADMIN)
  /** MAKE-020: sesi wajib ganti password dulu (route guard mengunci ke /ganti-password, menu disembunyikan). */
  const mustChangePassword = computed(() => user.value?.must_change_password === true)

  function setSession(nextUser: User, nextClaims: SessionClaims | null = null): void {
    user.value = nextUser
    claims.value = nextClaims
    status.value = 'authenticated'
  }

  function clearSession(): void {
    // CR-200 R1 (P2): keadaan sidebar (posisi gulir, submenu terbuka) milik sesi; jalur sesi habis juga mereset.
    resetKeadaanSidebar()
    resetSesiKonten()
    kosongkanFolderArsip()
    cabutObjectUrlArsip()
    // CR-313 R1: foto & daftar ulang tahun di memori milik sesi.
    kosongkanCacheUlangTahun()
    // CR-325: semua jalur sesi berakhir (Keluar, refresh gagal, 401, ganti password) sama bersihnya — cache opsi/konten per
    // sesi dan angka lonceng akun sebelumnya tidak boleh terbawa ke akun yang login berikutnya di tab yang sama.
    lupakanSemuaSimpanan()
    resetRingkasanNotifikasi()
    resetChatbot()
    resetHaloSimpeg()
    terapkanBatasUnggah()
    // MAKE-505 (AC-D04.7): peran petugas, badge, dan referensi modul Disiplin milik sesi.
    resetDisiplin()
    user.value = null
    claims.value = null
    status.value = 'guest'
  }

  /**
   * Validasi cookie ke backend (GET /auth/me). Aman dipanggil berulang: hanya hit API saat status belum diketahui.
   */
  async function fetchCurrentUser(force = false): Promise<boolean> {
    if (!force && status.value === 'authenticated') return true
    if (!force && status.value === 'guest') return false

    status.value = 'loading'
    try {
      const me = await authService.me()
      terapkanBatasUnggah(me.batas_unggah_mb)
      setSession(me.user, me.claims)
      return true
    } catch (err) {
      clearSession()
      // Refresh yang gagal karena server (5xx) tetap menuju halaman masuk, bukan layar kosong (CR-360).
      if (isApiError(err) && (err.status === 401 || err.status === null || err.original?.config?.url === REFRESH_PATH)) return false
      throw err
    }
  }

  async function login(payload: LoginPayload): Promise<User> {
    const result = await authService.login(payload)
    terapkanBatasUnggah(result.batas_unggah_mb)
    setSession(result.user, {
      role: result.user.user_level,
      id_unit: result.user.id_unit,
      id_satker: result.user.id_satker,
      exp: result.access_expires_at,
    })
    // Setiap login sukses (termasuk login ulang setelah 401) boleh memicu pengingat cuti lagi (PRD Fase 4 §6.4.7).
    resetPengingatCuti()
    // Popup konten tampil sekali per sesi login (PRD Fase 7 Q7-02): login baru mengosongkan penanda.
    resetSesiKonten()
    kosongkanFolderArsip()
    return result.user
  }

  async function logout(): Promise<void> {
    // Token push web perangkat ini dilepas selagi sesi masih sah (PRD Fase 6 F6-13, MAKE-066); gagal tidak menahan Keluar.
    await lepasTokenPush()
    try {
      await authService.logout()
    } catch (err) {
      // CR-360: selain 401, cookie sesi masih berlaku; jangan tampak keluar padahal belum.
      if (!isApiError(err) || err.status !== 401) {
        // CR-379: pengguna tetap masuk, jadi perangkat ini didaftarkan lagi supaya notifikasi tidak berhenti.
        void pulihkanTokenPush(() => status.value === 'authenticated')
        throw err
      }
    }
    clearSession()
  }

  /**
   * Ganti password (A-06). Sukses → backend mencabut SELURUH refresh token dan menghapus cookie sesi, jadi sesi lokal
   * cukup dikosongkan; pemanggil mengarahkan ke login. Sengaja TIDAK memanggil /auth/logout: cookie sudah tidak ada
   * → 401 → refresh gagal → authFailureHandler. Gagal (422/jaringan) → sesi tetap utuh.
   */
  async function changePassword(payload: ChangePasswordPayload): Promise<void> {
    await authService.changePassword(payload)
    clearSession()
  }

  return {
    user,
    claims,
    status,
    isAuthenticated,
    role,
    canManageUsers,
    canManageMasterData,
    mustChangePassword,
    setSession,
    clearSession,
    fetchCurrentUser,
    login,
    logout,
    changePassword,
  }
})
