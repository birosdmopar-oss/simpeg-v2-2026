/**
 * Teks dialog hapus cuti (CR-248, Figma B-17 `2774:116075`; putusan D-6 b19-6 disetujui Horii). Tombol tetap "Ya, hapus".
 * Dipakai daftar dan detail supaya teksnya sama.
 */
import type { CutiItem } from './types'

export const DESKRIPSI_HAPUS_CUTI = 'Pengajuan dihapus permanen dan dicatat di log audit. Saldo dan status pegawai dikembalikan bila sudah terpotong.'

export function judulHapusCuti(row: Pick<CutiItem, 'nama_jenis_cuti' | 'nama'> | null): string {
  return row ? `Hapus pengajuan ${row.nama_jenis_cuti} - ${row.nama}?` : 'Hapus pengajuan cuti?'
}
