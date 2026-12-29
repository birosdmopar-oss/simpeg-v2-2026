/**
 * Teks dialog hapus cuti (CR-248, Figma B-17 `2774:116075`; putusan D-6 b19-6 disetujui Horii). Tombol tetap "Ya, hapus".
 * Dipakai daftar dan detail supaya teksnya sama.
 */
import { formatTanggalIndonesia as tgl } from '@/shared/utils/dateTime'

import type { CutiItem } from './types'

/**
 * Periode cuti dalam bentuk penuh ("4 November 2026 s.d. 6 November 2026") untuk label aksesibel menu ⋮. Tampilan memakai
 * rentang ringkas (D-5), tetapi pembaca layar tetap mendapat tanggal lengkap seperti sebelum CR-248.
 */
export function periodePenuhCuti(row: Pick<CutiItem, 'tgl_mulai' | 'tgl_akhir'>): string {
  return row.tgl_mulai === row.tgl_akhir ? tgl(row.tgl_mulai) : `${tgl(row.tgl_mulai)} s.d. ${tgl(row.tgl_akhir)}`
}

export const DESKRIPSI_HAPUS_CUTI = 'Pengajuan dihapus permanen dan dicatat di log audit. Saldo dan status pegawai dikembalikan bila sudah terpotong.'

export function judulHapusCuti(row: Pick<CutiItem, 'nama_jenis_cuti' | 'nama'> | null): string {
  return row ? `Hapus pengajuan ${row.nama_jenis_cuti} - ${row.nama}?` : 'Hapus pengajuan cuti?'
}
