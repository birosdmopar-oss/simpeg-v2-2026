<script setup lang="ts">
/**
 * Impor QnA dari Excel (PRD Fase 8 v1.1 F8-37, §7.10.4): hanya `.xlsx` ≤ 2 MB (BE memeriksa isi, baris, dan judul kolom).
 * Hasil: ringkasan ditambah / kategori baru / tag baru + daftar baris dilewati dan galat. Ada galat → tidak ada baris
 * tersimpan (semua-atau-tidak); ringkasan galat datang sebagai data hasil atau sebagai 422 dengan `errors`.
 * CR-371: dialog V5 (`UiFormDialog`), unggah bergaya dropzone.
 */
import { Upload } from 'lucide-vue-next'
import { computed, nextTick, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import { FORM_INLINE_ALERT_CLASS } from '@/shared/components/formLayout'
import { UiButton, UiFileField, UiFormDialog, UiNotice } from '@/shared/ui'
import { galatPerKolom } from '@/shared/utils/galatKolom'

import { qnaChatbotService } from '../../services/chatbot.service'
import type { HasilImpor } from '../../types'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; imported: [] }>()

const berkas = ref<File | null>(null)
const mengunggah = ref(false)
const hasil = ref<HasilImpor | null>(null)
const galat = ref('')
const galatKolom = ref<string[]>([])
const kunciField = ref(0)

watch(
  () => props.open,
  (open) => {
    if (!open) return
    berkas.value = null
    hasil.value = null
    galat.value = ''
    galatKolom.value = []
    kunciField.value += 1
  },
)

/**
 * Setiap kali berkas berganti atau dilepas (termasuk ditolak sisi klien, mis. > 2 MB → `null`), galat server dan ringkasan
 * hasil lama dibersihkan (CR-134 T-03): keduanya milik unggahan sebelumnya, bukan berkas yang sekarang dipilih.
 */
function pilih(f: File | null): void {
  berkas.value = f
  hasil.value = null
  galat.value = ''
  galatKolom.value = []
}

const tutupEl = ref<{ $el: unknown } | null>(null)

const berhasil = computed(() => hasil.value !== null && hasil.value.galat.length === 0)

async function unggah(): Promise<void> {
  if (!berkas.value || mengunggah.value) return
  mengunggah.value = true
  galat.value = ''
  galatKolom.value = []
  hasil.value = null
  try {
    hasil.value = await qnaChatbotService.impor(berkas.value)
    if (hasil.value.galat.length === 0) {
      // Sukses: berkas dilepas dan tombol Impor hilang agar QnA tidak tersimpan dua kali (BE tidak mendedup, M-1).
      berkas.value = null
      kunciField.value += 1
      emit('imported')
      // Tombol Impor hilang; fokus dipindah ke "Tutup" agar fokus keyboard tidak lepas ke body (N-7).
      await nextTick()
      ;(tutupEl.value?.$el as HTMLElement | undefined)?.focus()
    }
  } catch (e) {
    galat.value = isApiError(e) ? e.message : 'Gagal mengimpor berkas.'
    galatKolom.value = Object.values(galatPerKolom(e)).filter((m) => m !== galat.value)
  } finally {
    mengunggah.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    title="Impor Excel"
    description="Gunakan template impor (4 kolom). Baris dengan pertanyaan atau jawaban kosong dilewati; satu baris galat lain membatalkan seluruh impor."
    size="md"
    :dirty="berkas !== null"
    :tahan="mengunggah"
    testid="chatbot-impor-dialog"
    @update:open="emit('update:open', $event)"
  >
    <div class="flex flex-col gap-4">
      <UiFileField appearance="dropzone" :key="kunciField" label="Berkas Excel" :allowed="['xlsx']" :max-mb="2" hint="Hanya .xlsx, maksimal 2 MB dan 1.000 baris." :disabled="mengunggah" :invalid="galat !== ''" @change="pilih" />
      <p v-if="galat" :class="FORM_INLINE_ALERT_CLASS" role="alert" data-testid="chatbot-impor-galat">
        {{ galat }}
        <template v-for="(m, i) in galatKolom" :key="i"><br />{{ m }}</template>
      </p>

      <div v-if="hasil" class="space-y-3" role="status" data-testid="chatbot-impor-hasil">
        <UiNotice :tone="berhasil ? 'success' : 'danger'">
          {{ berhasil ? 'Data QnA beserta Kategori dan Tag berhasil diimpor!' : 'Impor dibatalkan karena ada baris galat. Tidak ada data yang tersimpan.' }}
        </UiNotice>
        <dl v-if="berhasil" class="grid grid-cols-3 gap-2 text-center text-[0.8125rem] leading-5">
          <div class="rounded-v5-md bg-slate-50 p-2"><dt class="text-v5-text-muted">QnA ditambah</dt><dd class="text-h5 font-semibold" data-testid="impor-ditambah">{{ hasil.ditambah }}</dd></div>
          <div class="rounded-v5-md bg-slate-50 p-2"><dt class="text-v5-text-muted">Kategori baru</dt><dd class="text-h5 font-semibold">{{ hasil.kategori_baru }}</dd></div>
          <div class="rounded-v5-md bg-slate-50 p-2"><dt class="text-v5-text-muted">Tag baru</dt><dd class="text-h5 font-semibold">{{ hasil.tag_baru }}</dd></div>
        </dl>
        <div v-if="hasil.galat.length > 0">
          <p class="text-[0.8125rem] leading-5 font-medium text-danger-strong">Baris galat</p>
          <ul class="list-disc pl-5 text-[0.8125rem] leading-5 text-v5-text" data-testid="impor-daftar-galat">
            <li v-for="(b, i) in hasil.galat" :key="`${b.baris}-${i}`">Baris {{ b.baris }}: {{ b.alasan }}</li>
          </ul>
        </div>
        <div v-if="hasil.dilewati.length > 0">
          <p class="text-[0.8125rem] leading-5 font-medium text-v5-text">Baris dilewati</p>
          <ul class="list-disc pl-5 text-[0.8125rem] leading-5 text-v5-text-secondary" data-testid="impor-daftar-dilewati">
            <li v-for="b in hasil.dilewati" :key="`l${b.baris}`">Baris {{ b.baris }}: {{ b.alasan }}</li>
          </ul>
        </div>
      </div>
    </div>
    <template #footer="{ tutup }">
      <UiButton ref="tutupEl" variant="secondary" data-testid="chatbot-impor-tutup" @click="tutup">{{ berhasil ? 'Tutup' : 'Batal' }}</UiButton>
      <UiButton v-if="!berhasil" :disabled="!berkas || mengunggah" data-testid="chatbot-impor-kirim" @click="unggah"><Upload class="h-4 w-4" aria-hidden="true" /> {{ mengunggah ? 'Mengimpor...' : 'Impor' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
