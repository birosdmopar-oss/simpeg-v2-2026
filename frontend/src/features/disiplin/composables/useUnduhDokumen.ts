/** Unduh berkas dokumen kasus (blob → tautan sementara) dengan status per dokumen dan toast galat. */
import { ref } from 'vue'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { useToast } from '@/shared/ui'

import { disiplinService, pesanGalat } from '../services/disiplin.service'
import type { Dokumen } from '../types'

export function useUnduhDokumen(idKasus: () => number) {
  const toast = useToast()
  const mengunduh = ref<number | null>(null)

  async function unduh(dok: Dokumen): Promise<void> {
    if (mengunduh.value !== null) return
    mengunduh.value = dok.id
    try {
      simpanBerkas(await disiplinService.unduhBerkas(idKasus(), dok))
    } catch (err) {
      toast.error(pesanGalat(err, 'Berkas gagal diunduh.'))
    } finally {
      mengunduh.value = null
    }
  }

  return { mengunduh, unduh }
}
