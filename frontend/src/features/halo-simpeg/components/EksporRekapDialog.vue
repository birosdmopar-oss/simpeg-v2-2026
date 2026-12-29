<script setup lang="ts">
/**
 * Dialog ekspor rekap petugas Halo Simpeg (B4, MAKE-074 FE; E-09, AC-E08.14). Dibuka dari tab Antrean bila `bisa_ekspor`.
 * - Dua `UiTextField type="date"` (kalender lokal, nilai `YYYY-MM-DD`, tanpa `toISOString()`): maksimum = hari ini WIB [K
 *   legacy `endDate: '0'`]; urutan `ds` ≤ `de` dijaga silang oleh picker [K] (min/max). Tanggal ketikan di luar batas ditolak
 *   picker bersama (`UiDatePicker`: nilai dikosongkan + "Tanggal di luar rentang yang diizinkan." — pesan yang dilihat pengguna),
 *   jadi tidak terkirim.
 * - Validasi klien: kolom kosong → "Tanggal awal dan akhir wajib diisi." (teks BE §7.3a [V2]). Cabang `ds > de` hanya pengaman
 *   (tak terjangkau lewat picker, review B4 T4); teks BE "Tanggal awal tidak boleh melebihi tanggal akhir." tetap tampil di kolom
 *   bila 422 datang dari server.
 * - Hasil: kosong (200 JSON) → `UiNotice` pesan BE tanpa unduhan; berkas → `simpanBerkas` + dialog tertutup; 403 `bukan_petugas`
 *   → pesan BE + `petugas/saya` disegarkan; 422 per kolom → galat kolom; 422 `ekspor_terlalu_besar` → pesan BE.
 * CR-368: dialog V5 (`UiFormDialog`, label kiri; Figma `3227:278342`).
 */
import { Download } from 'lucide-vue-next'
import { computed, reactive, ref, useId, watch } from 'vue'

import { simpanBerkas } from '@/features/kepegawaian/services/berkasUnduhan'
import { isApiError } from '@/lib/axios'
import { FORM_INLINE_CLASS } from '@/shared/components/formLayout'
import { fokusGalat } from '@/shared/composables/useGalatForm'
import { UiButton, UiFormDialog, UiNotice, UiTextField } from '@/shared/ui'
import { galatPerKolom } from '@/shared/utils/galatKolom'

import { hariIniWib, TEKS_EKSPOR } from '../constants'
import { kodeGalat } from '../services/master.service'
import { tiketHaloService } from '../services/tiket.service'
import { muatPetugasSaya } from '../stores/haloSimpeg'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; berhasil: [nama: string] }>()

const formId = `${useId()}-form`
const form = reactive({ ds: '', de: '' })
const mengunduh = ref(false)
const submitted = ref(false)
const kosong = ref('')
const galatUmum = ref('')
const galatServer = ref<Record<string, string>>({})
const maks = ref(hariIniWib())
/**
 * Review B4 T2: generasi naik tiap `open` berubah. Respons ekspor dari generasi lama (dialog sudah ditutup lewat Batal/X/Esc atau
 * dibuka ulang) diabaikan: tanpa unduhan, tanpa pesan. Penutupan tidak dikunci (Batal = batal).
 */
let generasi = 0

watch(
  () => props.open,
  (open) => {
    generasi += 1
    if (!open) return
    mengunduh.value = false
    form.ds = ''
    form.de = ''
    submitted.value = false
    kosong.value = ''
    galatUmum.value = ''
    galatServer.value = {}
    maks.value = hariIniWib()
  },
  { immediate: true },
)

// Batas silang antarpicker [K]: ds ≤ de ≤ hari ini.
const maksDs = computed(() => (form.de && form.de < maks.value ? form.de : maks.value))
const minDe = computed(() => form.ds || undefined)

const galatKlien = computed<Record<string, string>>(() => {
  if (!form.ds || !form.de) return { ...(form.ds ? {} : { ds: TEKS_EKSPOR.wajib }), ...(form.de ? {} : { de: TEKS_EKSPOR.wajib }) }
  if (form.ds > form.de) return { ds: TEKS_EKSPOR.urutan }
  return {}
})
const err = (f: 'ds' | 'de'): string | undefined => galatServer.value[f] ?? (submitted.value ? galatKlien.value[f] : undefined)

function ubah(f: 'ds' | 'de', v: string): void {
  form[f] = v
  delete galatServer.value[f]
  kosong.value = ''
  galatUmum.value = ''
}

async function onSubmit(): Promise<void> {
  submitted.value = true
  kosong.value = ''
  galatUmum.value = ''
  galatServer.value = {}
  if (Object.keys(galatKlien.value).length > 0) return void fokusGalat()
  if (mengunduh.value) return
  const gen = generasi
  mengunduh.value = true
  try {
    const hasil = await tiketHaloService.ekspor(form.ds, form.de)
    if (gen !== generasi) return
    if (hasil.jenis === 'kosong') {
      kosong.value = hasil.pesan
      return
    }
    simpanBerkas({ blob: hasil.blob, nama: hasil.nama })
    emit('berhasil', hasil.nama)
    emit('update:open', false)
  } catch (e) {
    if (gen !== generasi) return
    galatServer.value = galatPerKolom(e)
    void fokusGalat()
    const pesan = isApiError(e) ? e.message : 'Ekspor gagal. Silakan coba lagi.'
    galatUmum.value = Object.values(galatServer.value).includes(pesan) ? '' : pesan
    if (kodeGalat(e) === 'bukan_petugas') void muatPetugasSaya(true)
  } finally {
    if (gen === generasi) mengunduh.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    title="Ekspor Rekap"
    description="Rekap pertanyaan dan jawaban Halo Simpeg per periode (Excel)."
    size="sm"
    testid="halo-ekspor-dialog"
    @update:open="emit('update:open', $event)"
  >
    <form :id="formId" :class="FORM_INLINE_CLASS" novalidate data-testid="halo-ekspor-form" @submit.prevent="onSubmit">
      <UiTextField
        layout="inline"
        :model-value="form.ds"
        name="ds"
        label="Tanggal Awal"
        type="date"
        required
        :max="maksDs"
        :state="err('ds') ? 'error' : 'default'"
        :help-text="err('ds')"
        @update:model-value="ubah('ds', $event)"
      />
      <UiTextField
        layout="inline"
        :model-value="form.de"
        name="de"
        label="Tanggal Akhir"
        type="date"
        required
        :min="minDe"
        :max="maks"
        :state="err('de') ? 'error' : 'default'"
        :help-text="err('de')"
        @update:model-value="ubah('de', $event)"
      />
      <p class="-mt-2 text-[0.8125rem] leading-5 text-v5-text-muted sm:pl-[12.25rem]" data-testid="halo-ekspor-petunjuk">Tanggal tidak boleh melewati hari ini.</p>
      <UiNotice v-if="kosong" tone="info" data-testid="halo-ekspor-kosong">{{ kosong }}</UiNotice>
      <!-- Review B4 T5: UiNotice danger sudah role="alert" (tanpa alert bersarang). -->
      <UiNotice v-if="galatUmum" tone="danger" data-testid="halo-ekspor-galat">{{ galatUmum }}</UiNotice>
    </form>
    <template #footer="{ tutup }">
      <UiButton variant="secondary" @click="tutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :disabled="mengunduh" data-testid="halo-ekspor-kirim"><Download class="h-4 w-4" aria-hidden="true" /> {{ mengunduh ? 'Mengekspor...' : 'Ekspor Excel' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
