/**
 * Aksi baris pengajuan PMK untuk halaman daftar dan detail: proses PIC (Proses / Setujui / Tolak), unduh berkas, dan
 * hapus. Memegang keadaan dialog/busy; pesan sukses/galat aksi → toast; `onSelesai` dipanggil setelah aksi sukses (muat ulang). Hak aksi TIDAK
 * diputuskan di sini — pemanggil hanya meneruskan kunci menu yang sudah disaring `aksi {}`/`aksi_tersedia[]` server.
 */
import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { segarkanRingkasanNotifikasi } from '@/features/notifikasi/composables/useRingkasanNotifikasi'
import { useToast } from '@/shared/ui'
import { ref } from 'vue'

import { pmkService } from '../services/pmk.service'
import type { AksiProsesPmk, KolomBerkasPmk, PmkItem } from '../types'

const PESAN_PROSES: Record<AksiProsesPmk, string> = {
  proses: 'Pengajuan PMK diproses.',
  setujui: 'Pengajuan PMK disetujui.',
  tolak: 'Pengajuan PMK ditolak.',
}

export function usePmkAksi(onSelesai: (aksi: 'proses' | 'hapus', id: number) => void | Promise<void>) {
  const toast = useToast()
  const busyId = ref<number | null>(null)

  const prosesOpen = ref(false)
  const prosesAksi = ref<AksiProsesPmk>('proses')
  const prosesRow = ref<PmkItem | null>(null)
  const prosesBusy = ref(false)
  const prosesError = ref('')

  const hapusOpen = ref(false)
  const hapusRow = ref<PmkItem | null>(null)

  /** Kunci menu → dialog/aksi. `edit` dan `detail` ditangani pemanggil. */
  function pilih(key: string, row: PmkItem): void {
    if (key === 'proses' || key === 'setujui' || key === 'tolak') {
      prosesRow.value = row
      prosesAksi.value = key
      prosesError.value = ''
      prosesOpen.value = true
    } else if (key.startsWith('berkas:')) {
      void unduh(row, key.slice('berkas:'.length) as KolomBerkasPmk)
    } else if (key === 'hapus') {
      hapusRow.value = row
      hapusOpen.value = true
    }
  }

  async function proses(payload: { reason_note?: string }): Promise<void> {
    const row = prosesRow.value
    if (!row) return
    prosesBusy.value = true
    prosesError.value = ''
    try {
      await pmkService.process(row.id, prosesAksi.value, payload.reason_note)
      prosesOpen.value = false
      void segarkanRingkasanNotifikasi() // CR-325: lonceng "Butuh approval" turun sesudah setujui/tolak.
      toast.success(PESAN_PROSES[prosesAksi.value])
      await onSelesai('proses', row.id)
    } catch (e) {
      prosesError.value = describeApiError(e).message
    } finally {
      prosesBusy.value = false
    }
  }

  async function hapus(): Promise<void> {
    const row = hapusRow.value
    hapusOpen.value = false
    if (!row) return
    busyId.value = row.id
    try {
      await pmkService.remove(row.id)
      toast.success('Pengajuan PMK dihapus.')
      await onSelesai('hapus', row.id)
    } catch (e) {
      toast.error(describeApiError(e).message)
    } finally {
      busyId.value = null
      hapusRow.value = null
    }
  }

  async function unduh(row: PmkItem, kolom: KolomBerkasPmk): Promise<void> {
    busyId.value = row.id
    try {
      simpanBerkas(await pmkService.berkas(row.id, kolom))
    } catch (e) {
      toast.error(describeApiError(e).message)
    } finally {
      busyId.value = null
    }
  }

  return { busyId, prosesOpen, prosesAksi, prosesRow, prosesBusy, prosesError, hapusOpen, hapusRow, pilih, proses, hapus, unduh }
}
