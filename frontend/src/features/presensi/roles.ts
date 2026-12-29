/**
 * Role per menu/halaman Modul D paket 5A (PRD `docs/fase5/PRD_Fase5A_Skema-SlipGaji-Presensi.md` §6, §7.8.2).
 * Tampilan menu & guard route hanya UX — RoleFilter backend tetap yang menegakkan (ADR-024).
 */
import { Role, type RoleCode } from '@/features/auth/types'

/** Slip Gaji pegawai (`hr/sl_gaji/list|mark_viewed|cetak` = 2, 6, 7; NIP dari token). */
export const SLIP_GAJI_PEGAWAI_ROLES: readonly RoleCode[] = [Role.PEGAWAI, Role.PTT, Role.PPPK]

/** Kelola Slip Gaji (`hr/sl_gaji/admin|import_*|edit_save|reset_access` = 1, 3; SG-2). */
export const SLIP_GAJI_ADMIN_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_SATKER]

/** Presensi Saya (`hr/services/local/po_in|po_out`, `hr/presensi/view_presensi|list_ptt` = 2, 6, 7). */
export const PRESENSI_PEGAWAI_ROLES: readonly RoleCode[] = [Role.PEGAWAI, Role.PTT, Role.PPPK]

/** Data Presensi (`hr/presensi/list_ad|list` = 1, 3, 4, 5; F5-15). */
export const PRESENSI_ADMIN_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1, Role.MENTERI]

/** Laporan Tukin — daftar pegawai (`hr/presensi/list_lt` = 1, 3; PRD 5C §6). */
export const TUKIN_DAFTAR_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_SATKER]

/** Laporan Tukin — pegawai Instansi Lain (`list_lt_il` = 1). */
export const TUKIN_IL_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN]

/** Laporan Tukin per pegawai (`laporan_tukin/{nip}` = 1..7): 2/6/7 hanya NIP sendiri, ditegakkan server (F5B-7). */
export const TUKIN_PER_PEGAWAI_ROLES: readonly RoleCode[] = [
  Role.SUPER_ADMIN,
  Role.PEGAWAI,
  Role.ADMIN_SATKER,
  Role.ADMIN_VIEW_ESELON1,
  Role.MENTERI,
  Role.PTT,
  Role.PPPK,
]

/** Laporan Tukin Saya (NIP akun): 2, 6, 7. */
export const TUKIN_SAYA_ROLES: readonly RoleCode[] = [Role.PEGAWAI, Role.PTT, Role.PPPK]

/** Rekap Kehadiran (5B MAKE-042, F5B-10; PRD 5C §6): role 1, 3, 4. Server memaksa lingkup role 3. */
export const REKAP_KEHADIRAN_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_SATKER, Role.ADMIN_VIEW_ESELON1]

/** Rekap Kehadiran: role yang boleh memilih Unit/Satker (role 4 lingkup penuh, server hanya memaksa role 3). */
export const REKAP_KEHADIRAN_PILIH_UNIT_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_VIEW_ESELON1]

/** Rekap Uang Makan (5B MAKE-042, F5B-20; PRD 5C §6): role 1, 3. Tab Instansi Lain hanya role 1 (F5B-6). */
export const REKAP_UANG_MAKAN_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_SATKER]
/** CR-307: Rekap Uang Makan Instansi Lain (rute `/presensi/uang-makan/il`) — role 1 saja (F5B-6). */
export const REKAP_UANG_MAKAN_IL_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN]
/** Penyesuaian Tukin per NIP (5B F5B-14, PRD 5C §6): CRUD hanya Super Admin (`PenyesuaianTukinController` role 1). */
export const PENYESUAIAN_TUKIN_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN]

/** Rekap Tukin (`hr/presensi/laporan_tukin_us_skp` = 1, 3; PRD 5C §6). Server memaksa lingkup role 3. */
export const REKAP_TUKIN_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN, Role.ADMIN_SATKER]

/** Rekap Tukin Instansi Lain (`laporan_tukin_us_skp_il` = 1). */
export const REKAP_TUKIN_IL_ROLES: readonly RoleCode[] = [Role.SUPER_ADMIN]
