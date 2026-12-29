/**
 * Tipe Modul A (snake_case end-to-end, ADR-023). Ditulis manual (ADR-030), mengikuti
 * backend/app/Controllers/Api/Auth/README.md.
 */

/** Kode role — sama persis dengan App\Constants\Role backend (Matriks Role x Endpoint Bagian 3). */
export const Role = {
  SUPER_ADMIN: 1,
  PEGAWAI: 2,
  ADMIN_SATKER: 3,
  ADMIN_VIEW_ESELON1: 4,
  MENTERI: 5,
  PTT: 6,
  PPPK: 7,
  PIMPINAN: 8,
} as const

export type RoleCode = (typeof Role)[keyof typeof Role]

export const ROLE_LABELS: Record<RoleCode, string> = {
  1: 'Super Admin',
  2: 'Pegawai / PNS',
  3: 'Admin Satker',
  4: 'Admin View / Eselon 1',
  5: 'Menteri',
  6: 'PTT',
  7: 'PPPK',
  8: 'Pimpinan',
}

/** Role yang boleh membuka menu Manajemen Akun (user/index,add,edit,delete = 1, 3). */
export const USER_MANAGEMENT_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_SATKER]

/**
 * Role pegawai (UL_PEGAWAI legacy, backend Role::UL_PEGAWAI): akun WAJIB punya NIP. Role lain boleh tanpa NIP
 * (DBV-010/CR-013), dengan nama wajib.
 */
export const UL_PEGAWAI: readonly RoleCode[] = [Role.PEGAWAI, Role.PTT, Role.PPPK]

/** Batas kolom akun (backend PenggunaModel). */
export const USERNAME_MAX = 100
export const NIP_MAX_DIGITS = 18
export const ACCOUNT_NAME_MAX = 150
export const ACCOUNT_EMAIL_MAX = 150

/** Identitas akun = id_pengguna; `nip` null untuk akun non-pegawai (role 1/3/4/5/8). */
export interface User {
  id_pengguna: number
  nip: string | null
  username: string
  name: string | null
  email: string | null
  user_level: RoleCode
  id_unit: string | null
  id_satker: string | null
  /** CR-390: nama satker akun (login, auth/me, dan daftar akun); kosong bila tidak dikirim atau satkernya tidak ada. */
  nama_satker?: string | null
  status: '0' | '1'
  last_login_at: string | null
  created_at: string | null
  updated_at: string | null
  /**
   * MAKE-020: password diatur sistem/admin → wajib diganti dulu. Selama true, backend menolak endpoint selain
   * auth/me, change-password, refresh, logout (403 `password_change_required`); FE mengunci ke halaman Ganti Password.
   */
  must_change_password?: boolean
}

export interface SessionClaims {
  role: RoleCode
  id_unit: string | null
  id_satker: string | null
  exp: number | null
}

export interface LoginPayload {
  username: string
  password: string
  captcha_token: string
}

export interface LoginResponse {
  batas_unggah_mb?: number
  user: User
  access_token: string
  access_expires_at: number
  refresh_expires_at: number
}

export interface MeResponse {
  batas_unggah_mb?: number
  user: User
  claims: SessionClaims
}

/** POST /auth/change-password (A-06). Sukses → seluruh sesi dicabut, cookie dihapus. */
export interface ChangePasswordPayload {
  old_password: string
  new_password: string
  new_password_confirmation: string
}

/** POST /auth/forgot-password (A-07). */
export interface ForgotPasswordPayload {
  username: string
  captcha_token: string
}

/** Respons selalu generik; `token`/`expires_at` HANYA ada di development (auth.exposeResetTokenInResponse). */
export interface ForgotPasswordResponse {
  accepted: boolean
  message: string
  token?: string
  expires_at?: string
}

/** POST /auth/reset-password (A-07). */
export interface ResetPasswordPayload {
  token: string
  new_password: string
  new_password_confirmation: string
}

export interface UserListQuery {
  search?: string
  user_level?: RoleCode | ''
  status?: '0' | '1' | ''
  id_satker?: string
  sort?: 'username' | 'nip' | 'name' | 'user_level' | 'status' | 'created_at' | 'last_login_at'
  order?: 'asc' | 'desc'
  page?: number
  per_page?: number
}

export interface UserListResponse {
  items: User[]
  total: number
  page: number
  per_page: number
}

export interface UserCreatePayload {
  /** Wajib untuk role 2/6/7; null untuk akun non-pegawai. */
  nip: string | null
  name?: string | null
  email?: string | null
  username?: string
  password: string
  user_level: RoleCode
  id_unit?: string | null
  id_satker?: string | null
  status?: '0' | '1'
}

/** `nip` hanya dikirim untuk menautkan akun yang belum punya NIP (NIP yang sudah ada tidak bisa diubah, B-06). */
export type UserUpdatePayload = Partial<UserCreatePayload>
