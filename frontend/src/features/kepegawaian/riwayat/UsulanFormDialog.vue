<script setup lang="ts">
/**
 * Dialog ajukan/ubah usulan mandiri (Karpeg/Karis, WS-1 M4 MAKE-007): isian pilihan Definisi (mis. jenis permohonan)
 * + satu isian berkas per kolom berkas (`berkas[<kolom>]`). Berkas wajib harus dipilih saat AJUKAN, dan saat UBAH bila
 * kolomnya masih kosong (berkas yang dipilih saat ubah MENGGANTI berkas lama). Galat server 422 (`errors.<kolom DDL>`,
 * `errors["berkas.<kolom>"]`, `errors.keluarga`) ditampilkan di isiannya / sebagai pesan umum.
 *
 * CR-233 (P3-a Kartu V5): kerangka `UiFormDialog` (40rem), berkas = dropzone, ringkasan galat berjudul ("Periksa kembali
 * isian Anda" + jumlah isian / "Tidak dapat terhubung ke server", teks CR-230). Isian & berkas tetap main (P-9).
 */
import { batasUnggahMb } from '@/shared/batasUnggah'
import { computed, nextTick, reactive, ref, watch } from 'vue'

import { fokusGalat } from '@/shared/composables/useGalatForm'
import { UiButton, UiFileField, UiFormDialog, UiNotice, UiSelect } from '@/shared/ui'

import type { ApiFailureKind } from '../services/apiErrors'

import type { RiwayatRow } from '../types'

import { fieldVisible, fieldWajib } from './riwayat.config'
import type { BerkasMap } from './riwayat.service'
import { adaBerkas } from './penandaBerkas'
import type { BerkasKolomDef, UsulanConfig } from './usulan.config'

const props = withDefaults(
  defineProps<{
    open: boolean
    config: UsulanConfig
    /** Baris yang diubah; null = ajukan baru. */
    row: RiwayatRow | null
    busy?: boolean
    /** Galat 422 server: kunci kolom DDL / `berkas.<kolom>`; `umum` = pesan lain. */
    serverErrors?: { fields: Record<string, string>; umum: string[]; kind?: ApiFailureKind } | null
  }>(),
  { busy: false, serverErrors: null },
)
const emit = defineEmits<{ 'update:open': [value: boolean]; submit: [values: Record<string, string>, berkas: BerkasMap] }>()

const values = reactive<Record<string, string>>({})
const berkas = reactive<BerkasMap>({})
const errors = ref<Record<string, string>>({})
/** Galat server berkas yang sudah dijawab dengan memilih berkas pengganti; hilang saat galat server baru datang (Q4R3-I1). */
const serverDijawab = reactive<Record<string, true>>({})

watch(
  () => props.serverErrors,
  (galat) => {
    for (const key of Object.keys(serverDijawab)) delete serverDijawab[key]
    if (!galat) return
    // CR-394: gagal tanpa galat per isian (mis. server/jaringan) → gulir ke pesan kegagalan yang BARU. `fokusGalat()` akan
    // berhenti di tanda galat pertama di dialog, yaitu kotak "Alasan penolakan" lama di atas formulir.
    if (Object.keys(galat.fields).length > 0) return void fokusGalat()
    void nextTick(() => document.querySelector('[data-testid="usulan-general-error"]')?.scrollIntoView?.({ block: 'nearest' }))
  },
)
// CR-389 (U-25): galat sebuah isian hilang begitu isian itu diubah.
watch(
  () => ({ ...values }),
  (baru, lama) => {
    for (const k of Object.keys(baru)) {
      if (baru[k] === lama[k]) continue
      delete errors.value[k]
      serverDijawab[k] = true
    }
  },
  { flush: 'sync' },
)

watch(
  () => [props.open, props.row] as const,
  ([open]) => {
    if (!open) return
    for (const f of props.config.fields) values[f.name] = props.row?.[f.name] == null ? '' : String(props.row[f.name])
    for (const key of Object.keys(berkas)) delete berkas[key]
    for (const key of Object.keys(serverDijawab)) delete serverDijawab[key]
    errors.value = {}
  },
  { immediate: true },
)

const visibleBerkas = computed(() => props.config.berkas)

function wajib(def: BerkasKolomDef): boolean {
  if (!def.wajib) return false
  if (def.wajibBila && !fieldVisible({ name: '', label: '', type: 'text', showWhen: def.wajibBila }, values)) return false
  return props.row === null || !adaBerkas(props.row[def.kolom])
}

function onFile(def: BerkasKolomDef, file: File | null): void {
  const next = { ...errors.value }
  delete next[`berkas.${def.kolom}`]
  errors.value = next
  if (file) {
    berkas[def.kolom] = file
    serverDijawab[`berkas.${def.kolom}`] = true
  } else delete berkas[def.kolom]
}

function submit(): void {
  const next: Record<string, string> = {}
  for (const f of props.config.fields) if (fieldWajib(f, values) && (values[f.name] ?? '').trim() === '') next[f.name] = `${f.label} wajib diisi`
  for (const def of props.config.berkas) if (wajib(def) && !berkas[def.kolom]) next[`berkas.${def.kolom}`] = `${def.label} wajib diunggah.`
  errors.value = next
  if (Object.keys(next).length > 0) return void fokusGalat()
  // Berkas bersyarat yang syaratnya tidak terpenuhi (mis. surat hilang untuk permohonan pertama) tidak dikirim.
  const kirim: BerkasMap = {}
  for (const def of props.config.berkas) {
    const file = berkas[def.kolom]
    if (file && (!def.wajibBila || fieldVisible({ name: '', label: '', type: 'text', showWhen: def.wajibBila }, values))) kirim[def.kolom] = file
  }
  emit('submit', { ...values }, kirim)
}

const jumlahGalatServer = computed(() => Object.keys(props.serverErrors?.fields ?? {}).filter((k) => !serverDijawab[k]).length)
const adaBanner = computed(() => Boolean(props.serverErrors) && (props.serverErrors!.umum.length > 0 || jumlahGalatServer.value > 0))
const judulBanner = computed(() => {
  if (props.serverErrors?.kind === 'network') return 'Tidak dapat terhubung ke server'
  if (!props.serverErrors?.kind || props.serverErrors.kind === 'validation') return 'Periksa kembali isian Anda'
  return ''
})

const error = (key: string): string => errors.value[key] ?? (serverDijawab[key] ? '' : (props.serverErrors?.fields[key] ?? ''))
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="`${row ? 'Ubah' : 'Ajukan'} ${config.singular}`"
    :description="`Berkas ${config.ekstensi.map((e) => e.toUpperCase()).join(', ')}, maksimal ${batasUnggahMb} MB. Kolom bertanda (*) wajib.`"
    testid="usulan-dialog"
    @update:open="emit('update:open', $event)"
  >
    <form id="usulan-form" novalidate data-testid="usulan-form" @submit.prevent="submit">
      <UiNotice v-if="row?.reason_note" tone="danger" class="mb-4" data-testid="usulan-alasan">Alasan penolakan: {{ row.reason_note }}</UiNotice>

      <div v-for="f in config.fields" :key="f.name" class="mb-5">
        <UiSelect
          v-model="values[f.name]"
          :label="f.label"
          :required="fieldWajib(f, values)"
          :disabled="busy"
          :options="f.options ?? []"
          :placeholder="`Pilih ${f.label.toLowerCase()}...`"
          :state="error(f.name) ? 'error' : 'default'"
          :help-text="error(f.name)"
          :data-field="f.name"
        />
      </div>

      <div class="grid grid-cols-1 gap-x-6 gap-y-5 md:grid-cols-2">
        <div v-for="def in visibleBerkas" :key="def.kolom" :data-testid="`usulan-berkas-${def.kolom}`">
          <UiFileField
            :label="wajib(def) ? `${def.label} *` : def.label"
            :allowed="config.ekstensi"
            :disabled="busy"
            appearance="dropzone"
            @change="(file) => onFile(def, file)"
          />
          <p v-if="row && adaBerkas(row[def.kolom])" class="mt-1 text-caption text-v5-text-muted">Sudah ada; pilih berkas untuk mengganti.</p>
          <p v-if="error(`berkas.${def.kolom}`)" role="alert" class="mt-1 text-caption text-danger" :data-testid="`usulan-berkas-error-${def.kolom}`">
            {{ error(`berkas.${def.kolom}`) }}
          </p>
        </div>
      </div>

      <UiNotice v-if="adaBanner" tone="danger" :title="judulBanner" class="mt-5" data-testid="usulan-general-error">
        <p v-if="judulBanner === 'Periksa kembali isian Anda' && jumlahGalatServer > 0" data-testid="usulan-jumlah-galat">
          Ada {{ jumlahGalatServer }} isian yang belum valid.
        </p>
        <p v-for="m in serverErrors?.umum ?? []" :key="m">{{ m }}</p>
      </UiNotice>
    </form>

    <template #footer="{ tutup: mintaTutup }">
      <UiButton variant="secondary" appearance="soft" :disabled="busy" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" form="usulan-form" :loading="busy" data-testid="usulan-save">{{ row ? 'Simpan Perubahan' : 'Ajukan' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
