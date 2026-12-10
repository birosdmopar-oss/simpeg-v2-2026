/**
 * Helper Detail Review / Detail History (CR-241): teks nilai, toast hasil proses, dan jenis yang diproses.
 * Teks tampil dari server (`*_tampil`) dipakai apa adanya; hanya nilai tanggal mentah `YYYY-MM-DD` yang diformat FE.
 */
import { formatTanggalIndonesia } from '@/shared/utils/dateTime'

import { teksPenandaBerkas } from './pengajuan'
import type { DetailApproval } from './types'

/** `tampil` (server) bila ada, selain itu nilai mentah; kosong → "—"; boolean → Ya/Tidak; tanggal → "3 Maret 2021". */
export function teksTampilApproval(tampil: string | null, mentah: unknown): string {
  let nilai: unknown = tampil !== null && tampil !== '' ? tampil : mentah
  if (nilai === null || nilai === undefined || nilai === '') return '—'
  if (typeof nilai === 'boolean') return nilai ? 'Ya' : 'Tidak'
  const penanda = teksPenandaBerkas(nilai)
  if (penanda !== null) return penanda
  if (typeof nilai === 'object') return '—'
  nilai = String(nilai)
  return /^\d{4}-\d{2}-\d{2}$/.test(nilai as string) ? formatTanggalIndonesia(nilai as string) : (nilai as string)
}

/** Teks toast sukses (teks main per keluarga jenis: biodata, usulan Karpeg/Karis, riwayat). */
export function teksHasilProses(d: DetailApproval, aksi: 'setujui' | 'tolak'): string {
  const hasil = aksi === 'setujui' ? 'disetujui' : 'ditolak'
  if (d.jenis === 'biodata') return `Pengajuan perubahan data umum ${hasil}.`
  if (d.kelompok === 'usulan' || d.jenis === 'karpeg' || d.jenis === 'kariskarsu') return `Usulan ${hasil}.`
  return `Data ${d.label_jenis} ${hasil}.`
}
