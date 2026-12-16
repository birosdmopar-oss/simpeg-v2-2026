<script setup lang="ts">
/**
 * Kelola arsip SK pada riwayat PMK final (role 1; `PUT pmk/{id}` tambah arsip, `DELETE pmk/{id}/arsip/{id}` hapus).
 * Batas 2 MB, jpg/jpeg/png/gif/pdf; minimal satu arsip harus tersisa (server menegakkan: 422 `errors.arsip`).
 * Tombol di dalam dialog (bukan baris tabel); hapus arsip memakai ConfirmDialog.
 *
 * CR-252 (V5 Fase 4, Figma H-09): kerangka `UiFormDialog`, daftar arsip sebagai `UiBarisBerkas` dengan Unduh per arsip
 * (putusan D-3; `GET pmk/{id}/arsip/{id_attachment}`, format dari nama berkas, tanpa ukuran D-1) + tombol Hapus, unggahan
 * `dropzone`. Teks, batas 2 MB, dan tombol "Unggah" (unggah langsung per berkas) tidak berubah.
 */
import { batasUnggahMb } from '@/shared/batasUnggah'
import { ref, watch } from 'vue'

import { describeApiError, splitValidationErrors } from '@/features/kepegawaian/services/apiErrors'
import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiBarisBerkas, UiButton, UiFileField, UiFormDialog, UiNotice } from '@/shared/ui'

import { pmkService } from '../services/pmk.service'
import type { ArsipPmk, RiwayatPmkItem } from '../types'

const props = defineProps<{ open: boolean; row: RiwayatPmkItem | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; berubah: [id: number, arsip: ArsipPmk[]] }>()

const BERKAS = { allowed: ['jpg', 'jpeg', 'png', 'gif', 'pdf'] } as const

const arsip = ref<ArsipPmk[]>([])
const berkas = ref<File | null>(null)
const kunci = ref(0)
const busy = ref(false)
const galat = ref('')
const hapusId = ref<number | null>(null)
const hapusOpen = ref(false)
/** Arsip yang sedang diunduh (satu unduhan sekaligus). */
const mengunduh = ref<number | null>(null)

async function unduh(idAttachment: number): Promise<void> {
  if (!props.row || mengunduh.value !== null) return
  mengunduh.value = idAttachment
  galat.value = ''
  try {
    simpanBerkas(await pmkService.arsip(props.row.id, idAttachment))
  } catch (e) {
    galat.value = describeApiError(e).message
  } finally {
    mengunduh.value = null
  }
}

watch(
  () => [props.open, props.row] as const,
  ([open, row]) => {
    if (!open) return
    arsip.value = row ? [...row.arsip] : []
    berkas.value = null
    kunci.value++
    galat.value = ''
  },
  { immediate: true },
)

function pesanGalat(e: unknown): string {
  const v = splitValidationErrors(e, ['arsip'])
  return v.fields.arsip ?? (v.general.length ? v.general.join(' ') : describeApiError(e).message)
}

async function unggah(): Promise<void> {
  if (!props.row || !berkas.value) {
    galat.value = 'Pilih berkas arsip terlebih dahulu.'
    return
  }
  busy.value = true
  galat.value = ''
  try {
    arsip.value = await pmkService.tambahArsip(props.row.id, berkas.value)
    berkas.value = null
    kunci.value++
    emit('berubah', props.row.id, arsip.value)
  } catch (e) {
    galat.value = pesanGalat(e)
  } finally {
    busy.value = false
  }
}

async function hapus(): Promise<void> {
  const id = hapusId.value
  hapusOpen.value = false
  if (!props.row || id === null) return
  busy.value = true
  galat.value = ''
  try {
    await pmkService.hapusArsip(props.row.id, id)
    arsip.value = arsip.value.filter((a) => a.id_attachment !== id)
    emit('berubah', props.row.id, arsip.value)
  } catch (e) {
    galat.value = pesanGalat(e)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :tahan="busy"
    :open="open"
    title="Arsip SK PMK"
    :description="`${row ? `SK ${row.no_sk}` : ''} — maksimal ${batasUnggahMb} MB, minimal satu arsip tersisa.`"
    size="md"
    testid="arsip-pmk-dialog"
    :dirty="berkas !== null"
    @update:open="(v) => (!busy ? emit('update:open', v) : undefined)"
  >
    <UiNotice v-if="galat" appearance="v5" tone="danger" class="mb-4" data-testid="arsip-pmk-error">{{ galat }}</UiNotice>

    <ul class="mb-5 flex flex-col gap-3" data-testid="arsip-pmk-list">
      <li v-for="a in arsip" :key="a.id_attachment" class="flex items-center gap-2" :data-testid="`arsip-pmk-${a.id_attachment}`">
        <!-- D-3: Unduh per arsip di dalam dialog (endpoint yang sama dengan item ⋮ baris). -->
        <UiBarisBerkas
          class="min-w-0 flex-1"
          :nama="a.display_name ?? `Arsip ${a.id_attachment}`"
          bisa-unduh
          :mengunduh="mengunduh === a.id_attachment"
          :disabled="busy || (mengunduh !== null && mengunduh !== a.id_attachment)"
          :testid="`arsip-pmk-berkas-${a.id_attachment}`"
          @unduh="unduh(a.id_attachment)"
        />
        <UiButton size="sm" appearance="soft" variant="error" :disabled="busy || mengunduh !== null" :data-testid="`arsip-pmk-hapus-${a.id_attachment}`" @click="((hapusId = a.id_attachment), (hapusOpen = true))">Hapus</UiButton>
      </li>
      <li v-if="arsip.length === 0" class="text-[0.875rem] text-v5-text-muted">Belum ada arsip.</li>
    </ul>

    <UiFileField :key="kunci" label="Tambah Arsip SK" :allowed="[...BERKAS.allowed]" appearance="dropzone" @change="(f) => (berkas = f)" />

    <template #footer="{ tutup: mintaTutup }">
      <UiButton type="button" appearance="soft" variant="secondary" :disabled="busy" @click="mintaTutup">Tutup</UiButton>
      <UiButton type="button" :loading="busy" data-testid="arsip-pmk-unggah" @click="unggah">Unggah</UiButton>
    </template>
  </UiFormDialog>

  <ConfirmDialog
    :open="hapusOpen"
    title="Hapus arsip SK?"
    description="Arsip dihapus permanen. Minimal satu arsip harus tersisa."
    confirm-label="Ya, hapus"
    danger
    @update:open="(v) => (hapusOpen = v)"
    @confirm="hapus"
  />
</template>
