<script setup lang="ts">
/**
 * Proses PIC Tugas/Izin Belajar (`POST {jenis}/{id}/process`). Dialog sendiri, BUKAN `ApprovalDialog`, karena ada isian SK:
 * Setujui → isian SK (server menegakkan wajib dan efek final); Tolak → `reason_note` (server menegakkan wajib dan ≤ 255
 * byte). Hitung byte di FE hanya bantuan. Galat 422 per kolom ditampilkan di field masing-masing.
 *
 * CR-251 (V5 Fase 4, Figma F-08/F-09): kerangka `UiFormDialog`, alasan memakai `UiTextarea` (penghitung byte tetap),
 * surat memakai `UiFileField appearance="dropzone"`. Isian, validasi, dan teks tetap main.
 */
import { computed, reactive, ref, watch } from 'vue'

import { describeApiError, splitValidationErrors } from '@/features/kepegawaian/services/apiErrors'
import { segarkanRingkasanNotifikasi } from '@/features/notifikasi/composables/useRingkasanNotifikasi'
import { FORM_ALERT_CLASS, FORM_GRID_CLASS, FORM_WIDE_CLASS } from '@/shared/components/formLayout'
import { useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiFileField, UiFormDialog, UiTextarea, UiTextField } from '@/shared/ui'

import type { StudiConfig } from '../studiConfig'
import { kolomSkStudi, type BerkasForm, type StudiItem, type StudiService } from '../services/studi.service'

export type AksiProsesStudi = 'setujui' | 'tolak'

const props = defineProps<{ open: boolean; row: StudiItem | null; aksi: AksiProsesStudi; cfg: StudiConfig; service: StudiService }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const MAKS_ALASAN_BYTE = 255
const berkas = reactive<BerkasForm>({})
const kunciBerkas = ref(0)
const errors = ref<Record<string, string>>({})
const umum = ref('')
const busy = ref(false)
const isian = reactive({ no_sk: '', tgl_sk: '', ds: '', no_ds: '', tgl_ds: '', perihal_ds: '', reason_note: '' })

const sk = computed(() => kolomSkStudi(props.cfg.jenis))

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum,
  isian: () => {
    const { no_sk, tgl_sk, ds, no_ds, tgl_ds, perihal_ds, reason_note } = isian
    const k = sk.value
    return { reason_note, no_sk, tgl_sk, [k.no_sk]: no_sk, [k.tgl_sk]: tgl_sk, [k.ds]: ds, [k.no_ds]: no_ds, [k.tgl_ds]: tgl_ds, [k.perihal_ds]: perihal_ds, ...berkas }
  },
})
const judulAksi = computed(() => (props.aksi === 'setujui' ? 'Setujui' : 'Tolak'))
const bytes = computed(() => new TextEncoder().encode(isian.reason_note).length)
const KOLOM_KNOWN = computed(() => ['aksi', 'reason_note', 'no_sk', 'tgl_sk', ...Object.values(sk.value), ...(props.cfg.berkasProses ? [props.cfg.berkasProses] : [])])

watch(
  () => props.open,
  (open) => {
    if (!open) return
    errors.value = {}
    umum.value = ''
    for (const k of Object.keys(berkas)) delete berkas[k]
    kunciBerkas.value++
    Object.assign(isian, { no_sk: '', tgl_sk: '', ds: '', no_ds: '', tgl_ds: '', perihal_ds: '', reason_note: '' })
  },
  { immediate: true },
)

function payload(): Record<string, string> {
  if (props.aksi === 'tolak') return { aksi: 'tolak', reason_note: isian.reason_note }
  return {
    aksi: 'setujui',
    [sk.value.no_sk]: isian.no_sk,
    [sk.value.tgl_sk]: isian.tgl_sk,
    [sk.value.ds]: isian.ds,
    [sk.value.no_ds]: isian.no_ds,
    [sk.value.tgl_ds]: isian.tgl_ds,
    [sk.value.perihal_ds]: isian.perihal_ds,
  }
}

async function simpan(): Promise<void> {
  if (!props.row) return
  busy.value = true
  errors.value = {}
  umum.value = ''
  try {
    await props.service.proses(props.row.id, payload(), berkas)
    void segarkanRingkasanNotifikasi() // CR-325: lonceng "Butuh approval" turun sesudah setujui/tolak.
    emit('saved')
    emit('update:open', false)
  } catch (e) {
    const v = splitValidationErrors(e, KOLOM_KNOWN.value)
    errors.value = v.fields
    umum.value = v.general.length ? v.general.join(' ') : Object.keys(v.fields).length ? '' : describeApiError(e).message
  } finally {
    busy.value = false
  }
}

function tutup(): void {
  if (!busy.value) emit('update:open', false)
}

const state = (k: string): 'default' | 'error' => (errors.value[k] ? 'error' : 'default')
const pesan = (k: string): string | undefined => errors.value[k] || undefined
</script>

<template>
  <UiFormDialog
    :tahan="busy"
    :open="open"
    :title="`${judulAksi} ${cfg.judul}`"
    :description="aksi === 'setujui' ? 'Isi data SK. Persetujuan bersifat final.' : 'Tulis alasan penolakan untuk pegawai.'"
    size="lg"
    :testid="`${cfg.testid}-proses-dialog`"
    @update:open="(v) => (v ? emit('update:open', true) : tutup())"
  >
    <form :id="`${cfg.testid}-proses-form`" :class="FORM_GRID_CLASS" novalidate :data-testid="`${cfg.testid}-proses-form`" @submit.prevent="simpan">
      <p v-if="umum" role="alert" :class="FORM_ALERT_CLASS" :data-testid="`${cfg.testid}-proses-error`">{{ umum }}</p>

      <template v-if="aksi === 'setujui'">
        <UiTextField v-model="isian.no_sk" appearance="v5" label="No. SK" required :state="state(sk.no_sk)" :help-text="pesan(sk.no_sk)" />
        <UiTextField v-model="isian.tgl_sk" appearance="v5" type="date" label="Tanggal SK" required :state="state(sk.tgl_sk)" :help-text="pesan(sk.tgl_sk)" />
        <UiTextField v-model="isian.ds" appearance="v5" label="Dasar SK" required :state="state(sk.ds)" :help-text="pesan(sk.ds)" />
        <UiTextField v-model="isian.no_ds" appearance="v5" label="No. Dasar" required :state="state(sk.no_ds)" :help-text="pesan(sk.no_ds)" />
        <UiTextField v-model="isian.tgl_ds" appearance="v5" type="date" label="Tanggal Dasar" :state="state(sk.tgl_ds)" :help-text="pesan(sk.tgl_ds)" />
        <UiTextField v-model="isian.perihal_ds" appearance="v5" label="Perihal Dasar" :state="state(sk.perihal_ds)" :help-text="pesan(sk.perihal_ds)" />
      </template>

      <div v-else :class="FORM_WIDE_CLASS">
        <UiTextarea
          v-model="isian.reason_note"
          label="Alasan Penolakan"
          required
          :rows="4"
          :error="pesan('reason_note')"
          :hint="`${bytes}/${MAKS_ALASAN_BYTE} byte. Huruf biasa 1 byte; tanda kutip dari Word dan emoji 3 sampai 4 byte.`"
          :testid="`${cfg.testid}-alasan`"
        />
      </div>

      <div v-if="cfg.berkasProses && aksi === 'setujui'" :class="FORM_WIDE_CLASS">
        <UiFileField
          :key="kunciBerkas"
          appearance="dropzone"
          label="Surat (opsional, PDF)"
          :allowed="['pdf']"
          @change="(f: File | null) => (berkas[cfg.berkasProses as string] = f ?? undefined)"
        />
        <p v-if="pesan(cfg.berkasProses)" role="alert" class="mt-1 text-caption text-danger">{{ pesan(cfg.berkasProses) }}</p>
      </div>
    </form>

    <template #footer="{ tutup: mintaTutup }">
      <UiButton variant="secondary" appearance="soft" :disabled="busy" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" :variant="aksi === 'tolak' ? 'error' : 'primary'" :form="`${cfg.testid}-proses-form`" :disabled="busy" :data-testid="`${cfg.testid}-proses-simpan`">{{ busy ? 'Memproses…' : judulAksi }}</UiButton>
    </template>
  </UiFormDialog>
</template>
