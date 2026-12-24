<script setup lang="ts">
/**
 * Dialog unggah dokumen kasus / ganti versi (AC-D04.3, BE `DokumenKasus`): berkas ≤ 10 MB pdf/jpg/jpeg/png diperiksa di
 * klien sebelum dikirim; mengganti versi (dokumen sudah ada) wajib alasan versi K02–K04. Backend tetap mengikat.
 */
import { computed, reactive, ref, watch } from 'vue'

import { UiButton, UiFileField, UiFormDialog, UiNotice, UiSelect, UiTextField, useToast } from '@/shared/ui'

import { BERKAS_EKSTENSI, BERKAS_MAKS_MB, KELOMPOK_VERSI } from '../constants'
import { galatBerkas, hariIniLokal } from '../kasus'
import { disiplinService, galatKolom, pesanGalat } from '../services/disiplin.service'
import type { Dokumen, KodeAlasan } from '../types'

const props = defineProps<{
  open: boolean
  idKasus: number
  kode: string
  nama: string
  /** Versi aktif saat ini; ada = mengganti versi. */
  aktif: Dokumen | null
  kodeAlasan: KodeAlasan[]
  /** Kode alasan versi yang diizinkan (mis. D2.2 di Tahap 3 hanya K04, AC-D05.10); kosong = semua kelompok versi. */
  alasanDiizinkan?: string[]
  /** MAKE-516 keputusan 13: DK.1 koreksi ubah/tanggal wajib bernomor dan bertanggal (nomor/tanggal SK riwayat hukdis). */
  wajibNomorTanggal?: boolean
  /** Petunjuk singkat di atas isian (mis. batas lampiran riwayat untuk D5.1/DK.1). */
  catatan?: string
}>()

const emit = defineEmits<{ 'update:open': [value: boolean]; terunggah: [dokumen: Dokumen]; galat: [err: unknown] }>()

const toast = useToast()
const mengganti = computed(() => props.aktif !== null)
const opsiAlasan = computed(() =>
  props.kodeAlasan
    .filter((k) => k.kelompok === KELOMPOK_VERSI && k.status === 1 && (!props.alasanDiizinkan?.length || props.alasanDiizinkan.includes(k.kode)))
    .map((k) => ({ value: k.kode, label: `${k.kode} — ${k.alasan}` })),
)

const isian = reactive({ nomor: '', tanggal: '', penandatangan: '', alasan_versi: '' })
const berkas = ref<File | null>(null)
const galat = ref<Record<string, string>>({})
const galatUmum = ref('')
const mengirim = ref(false)
const kunciBerkas = ref(0)

watch(
  () => props.open,
  (buka) => {
    if (!buka) return
    Object.assign(isian, { nomor: '', tanggal: '', penandatangan: '', alasan_versi: '' })
    berkas.value = null
    galat.value = {}
    galatUmum.value = ''
    kunciBerkas.value += 1
  },
)

async function kirim(): Promise<void> {
  galatUmum.value = ''
  galat.value = galatBerkas(berkas.value, mengganti.value, isian.alasan_versi)
  if (props.wajibNomorTanggal) {
    if (isian.nomor.trim() === '') galat.value.nomor = 'Nomor dokumen wajib diisi.'
    if (isian.tanggal === '') galat.value.tanggal = 'Tanggal dokumen wajib diisi.'
  }
  if (Object.keys(galat.value).length > 0 || !berkas.value) return
  mengirim.value = true
  try {
    const dok = await disiplinService.unggahDokumen(props.idKasus, {
      kode: props.kode,
      nomor: isian.nomor,
      tanggal: isian.tanggal,
      penandatangan: isian.penandatangan,
      alasan_versi: mengganti.value ? isian.alasan_versi : '',
      berkas: berkas.value,
    })
    toast.success(`${props.kode} versi ${dok.versi} terunggah.`)
    emit('terunggah', dok)
    emit('update:open', false)
  } catch (err) {
    galat.value = galatKolom(err)
    galatUmum.value = pesanGalat(err, 'Dokumen gagal diunggah.')
    emit('galat', err)
  } finally {
    mengirim.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="mengganti ? `Ganti versi ${kode}` : `Unggah ${kode}`"
    :description="nama"
    size="md"
    testid="disiplin-unggah-dialog"
    @update:open="emit('update:open', $event)"
  >
    <form id="disiplin-unggah-form" class="flex flex-col gap-4" novalidate @submit.prevent="kirim">
      <UiNotice v-if="galatUmum" tone="danger" data-testid="disiplin-unggah-galat">{{ galatUmum }}</UiNotice>
      <p v-if="catatan" class="text-sm text-slate-600" data-testid="disiplin-unggah-catatan">{{ catatan }}</p>
      <p v-if="mengganti && aktif" class="text-sm text-slate-600">
        Versi aktif: v{{ aktif.versi }} · {{ aktif.nama_berkas }}. Versi lama tetap tersimpan di riwayat.
      </p>
      <div>
        <UiFileField
          :key="kunciBerkas"
          label="Berkas"
          :allowed="BERKAS_EKSTENSI"
          :max-mb="BERKAS_MAKS_MB"
          appearance="dropzone"
          @change="berkas = $event"
        />
        <p v-if="galat.berkas" class="mt-1 text-sm text-red-700" role="alert" data-testid="disiplin-unggah-galat-berkas">{{ galat.berkas }}</p>
      </div>
      <UiSelect
        v-if="mengganti"
        v-model="isian.alasan_versi"
        label="Alasan versi baru"
        :options="opsiAlasan"
        placeholder="Pilih alasan"
        required
        :state="galat.alasan_versi ? 'error' : 'default'"
        :help-text="galat.alasan_versi"
        data-testid="disiplin-unggah-alasan"
      />
      <div class="grid gap-4 sm:grid-cols-2">
        <UiTextField
          v-model="isian.nomor"
          label="Nomor dokumen"
          :placeholder="wajibNomorTanggal ? undefined : 'Opsional'"
          :required="wajibNomorTanggal"
          :max-chars="100"
          :state="galat.nomor ? 'error' : 'default'"
          :help-text="galat.nomor"
          data-testid="disiplin-unggah-nomor"
        />
        <UiTextField
          v-model="isian.tanggal"
          type="date"
          label="Tanggal dokumen"
          :required="wajibNomorTanggal"
          data-testid="disiplin-unggah-tanggal"
          :max="hariIniLokal()"
          :state="galat.tanggal ? 'error' : 'default'"
          :help-text="galat.tanggal"
        />
      </div>
      <UiTextField
        v-model="isian.penandatangan"
        label="Penandatangan"
        placeholder="Opsional"
        :max-chars="150"
        :state="galat.penandatangan ? 'error' : 'default'"
        :help-text="galat.penandatangan"
      />
    </form>
    <template #footer>
      <UiButton variant="secondary" appearance="outline" :disabled="mengirim" @click="emit('update:open', false)">Batal</UiButton>
      <UiButton type="submit" form="disiplin-unggah-form" :loading="mengirim" data-testid="disiplin-unggah-kirim">Unggah</UiButton>
    </template>
  </UiFormDialog>
</template>
