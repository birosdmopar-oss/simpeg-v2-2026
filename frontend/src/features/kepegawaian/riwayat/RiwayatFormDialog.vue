<script setup lang="ts">
/**
 * Dialog tambah/ubah satu riwayat (Radix Vue Dialog, pola sama dengan dialog Akun/Master Data). Isinya
 * RiwayatFieldForm yang dirender dari konfigurasi jenis. `initial` null = tambah, ada = ubah. `fields` menimpa isian
 * konfigurasi (mis. ditambah isian `status` untuk role yang memilih status saat ubah).
 *
 * CR-231 (Figma 2428:19263 / 2428:19922): kerangka `UiFormDialog` V5 (640 px, judul + ×, badan bergulir, latar blur) dan
 * isian `RiwayatFieldForm appearance="v5"`; judul & isian tetap pola main.
 */
import { UiFormDialog } from '@/shared/ui'

import type { RiwayatValidationErrors } from '../services/apiErrors'

import RiwayatFieldForm from './RiwayatFieldForm.vue'
import type { FieldDef, PratinjauDef, RiwayatJenisConfig } from './riwayat.config'
import type { BerkasMap } from './riwayat.service'

defineProps<{
  open: boolean
  config: RiwayatJenisConfig
  initial: Record<string, string> | null
  /** Pratinjau isian turunan form tambah (MAKE-017). */
  pratinjau?: { def: PratinjauDef; muat: (query: Record<string, string>) => Promise<Record<string, unknown>> } | null
  /** Baris yang diedit (diteruskan ke isian hitung `compute`). */
  baris?: Readonly<Record<string, unknown>> | null
  fields?: FieldDef[]
  lampiranTersimpan?: Record<number, number>
  kolomTerisi?: Record<string, boolean>
  serverErrors?: RiwayatValidationErrors | null
  busy?: boolean
}>()
const emit = defineEmits<{
  'update:open': [value: boolean]
  submit: [values: Record<string, string>, berkas: BerkasMap, jamak: Record<string, string[]>]
}>()

/** Nilai awal mode tambah: objek tetap, bukan `{}` baru di setiap render (CR-055 Q4R2-F1). */
const KOSONG: Record<string, string> = {}
</script>

<template>
  <UiFormDialog
    v-slot="{ tutup: mintaTutup }"
    :open="open"
    :title="`${initial ? 'Edit' : 'Tambah'} ${config.singular}`"
    description="Kolom bertanda (*) wajib diisi."
    testid="riwayat-dialog"
    @update:open="emit('update:open', $event)"
  >
    <RiwayatFieldForm
      :key="(fields ?? config.fields).map((f) => f.name).join()"
      :fields="fields ?? config.fields"
      :lampiran="config.lampiran"
      :mode="initial ? 'edit' : 'create'"
      :initial="initial ?? KOSONG"
      :baris="baris ?? null"
      :pratinjau="pratinjau ?? null"
      :lampiran-tersimpan="lampiranTersimpan ?? {}"
      :berkas-kolom="config.berkasKolom ?? []"
      :kolom-terisi="kolomTerisi ?? {}"
      :server-errors="serverErrors ?? null"
      :busy="busy"
      :submit-label="initial ? 'Simpan Perubahan' : 'Simpan'"
      cancel-label="Batal"
      testid="riwayat"
      appearance="v5"
      @submit="(values, berkas, jamak) => emit('submit', values, berkas, jamak)"
      @cancel="mintaTutup"
    />
  </UiFormDialog>
</template>
