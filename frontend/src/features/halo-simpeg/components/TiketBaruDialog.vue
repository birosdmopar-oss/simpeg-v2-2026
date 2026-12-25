<script setup lang="ts">
/**
 * Form tiket baru (E-03, B2): kategori aktif (`GET kategori/opsi`), subjek ≤ 250, pesan ≤ 5.000, lampiran opsional
 * (9 ekstensi, ≤ 5 MB). Hanya dipasang untuk role 2/6/7 (pemanggil). Validasi klien = batas & teks BE (`tiketBaruFormSchema`);
 * 422 BE per kolom (`id_question_category`, `subject`, `msg`, `arsip`) dan 429 throttle ditampilkan dari amplop.
 * Pesan galat yang sudah tampil di kolom tidak diulang di notice atas form (pola CR-134 T-02).
 * CR-368: dialog V5 (`UiFormDialog`, label kiri; Figma `3227:278342`).
 */
import { Send } from 'lucide-vue-next'
import { computed, reactive, ref, useId, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import { FORM_INLINE_ALERT_CLASS, FORM_INLINE_CLASS } from '@/shared/components/formLayout'
import { fokusGalat, useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiFileField, UiFormDialog } from '@/shared/ui'
import { galatPerKolom } from '@/shared/utils/galatKolom'

import { BATAS_TIKET, EKSTENSI_LAMPIRAN } from '../constants'
import { tiketBaruFormSchema } from '../schemas'
import { kategoriHaloService } from '../services/master.service'
import { buatTiket } from '../stores/tiket'
import type { KategoriOpsi, TiketDetail } from '../types'
import { TEKS_SUKSES_TIKET_BARU } from '../constants'
import { BARIS_FORM_CLASS } from '../tampilan'

const props = defineProps<{ open: boolean }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; dibuat: [tiket: TiketDetail, pesan: string] }>()

const formId = `${useId()}-form`
const form = reactive({ id_kategori: '', subjek: '', pesan: '' })
const arsip = ref<File | null>(null)
const kunciBerkas = ref(0)
const opsi = ref<KategoriOpsi[]>([])
const memuatOpsi = ref(false)
const galatOpsi = ref('')
const submitting = ref(false)
const submitted = ref(false)
/** Review B2 Q3: sesudah tiket berhasil dibuat, fokus dipindah ke judul thread baru — FocusScope Radix tidak boleh mengembalikan
 * fokus ke tombol "Tambah Pertanyaan" saat dialog ditutup. */
const berhasil = ref(false)
const formError = ref('')
const serverErrors = ref<Record<string, string>>({})

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({ galat: serverErrors, umum: formError, isian: () => ({ ...form, arsip: arsip.value }) })

const opsiKategori = computed(() => opsi.value.map((k) => ({ value: String(k.id), label: k.nama })))

async function muatOpsi(): Promise<void> {
  memuatOpsi.value = true
  galatOpsi.value = ''
  try {
    opsi.value = await kategoriHaloService.opsi()
  } catch (e) {
    galatOpsi.value = isApiError(e) ? e.message : 'Pilihan kategori tidak dapat dimuat.'
  } finally {
    memuatOpsi.value = false
  }
}

watch(
  () => props.open,
  (open) => {
    if (!open) return
    berhasil.value = false
    form.id_kategori = ''
    form.subjek = ''
    form.pesan = ''
    arsip.value = null
    kunciBerkas.value += 1
    submitted.value = false
    formError.value = ''
    serverErrors.value = {}
    void muatOpsi()
  },
  { immediate: true },
)

const isian = computed(() => ({
  id_kategori: form.id_kategori === '' ? null : Number(form.id_kategori),
  subjek: form.subjek,
  pesan: form.pesan,
  arsip: arsip.value,
}))

const galatKlien = computed<Record<string, string>>(() => {
  const r = tiketBaruFormSchema.safeParse(isian.value)
  if (r.success) return {}
  const e: Record<string, string> = {}
  for (const i of r.error.issues) {
    const k = String(i.path[0] ?? '')
    if (!(k in e)) e[k] = i.message
  }
  return e
})

/** Nama kolom BE → field form. */
const PETA: Record<string, string> = { id_question_category: 'id_kategori', subject: 'subjek', msg: 'pesan', arsip: 'arsip' }

function err(f: string): string | undefined {
  return serverErrors.value[f] ?? (submitted.value ? galatKlien.value[f] : undefined)
}

function pilihBerkas(f: File | null): void {
  arsip.value = f
  delete serverErrors.value.arsip
}

async function onSubmit(): Promise<void> {
  submitted.value = true
  formError.value = ''
  serverErrors.value = {}
  if (Object.keys(galatKlien.value).length > 0) return void fokusGalat()
  if (submitting.value) return
  submitting.value = true
  try {
    const hasil = await buatTiket(tiketBaruFormSchema.parse(isian.value))
    berhasil.value = hasil !== null
    // CR-142 T-B1: notice sukses = `message` BE (CR-143), cadangan teks legacy bila kosong.
    if (hasil) emit('dibuat', hasil.tiket, hasil.pesan ?? TEKS_SUKSES_TIKET_BARU)
    emit('update:open', false)
  } catch (e) {
    const galat = galatPerKolom(e, (k) => PETA[k] ?? k)
    // Dikosongkan sebelum galat dipasang: perubahan isian menghapus galat kolomnya (CR-389).
    if (galat.id_kategori) form.id_kategori = ''
    serverErrors.value = galat
    const pesan = isApiError(e) ? e.message : 'Terjadi kesalahan. Silakan coba lagi.'
    formError.value = Object.values(serverErrors.value).includes(pesan) ? '' : pesan
    // Review B2 P5 (b): kategori dinonaktifkan/dihapus di sela → kosongkan pilihan dan muat ulang opsi (galat tetap tampil).
    if (galat.id_kategori) void muatOpsi()
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    title="Tambah Pertanyaan"
    description="Pertanyaan dikirim ke petugas Halo Simpeg sesuai kategori."
    size="md"
    :tahan="submitting"
    testid="halo-tiket-baru-dialog"
    @update:open="emit('update:open', $event)"
    @close-auto-focus="(e: Event) => berhasil && e.preventDefault()"
  >
    <form :id="formId" :class="FORM_INLINE_CLASS" novalidate data-testid="halo-tiket-baru-form" @submit.prevent="onSubmit">
      <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert" data-testid="halo-tiket-baru-galat">{{ formError }}</p>
      <p v-if="galatOpsi" :class="FORM_INLINE_ALERT_CLASS" role="alert">{{ galatOpsi }}</p>
      <FormField
        v-model="form.id_kategori"
        layout="inline"
        name="id_kategori"
        label="Kategori"
        type="select"
        required
        :placeholder="memuatOpsi ? 'Memuat...' : 'Pilih kategori'"
        :options="opsiKategori"
        :error="err('id_kategori')"
      />
      <FormField v-model="form.subjek" layout="inline" name="subjek" label="Subjek" placeholder="Tulis subjek pertanyaan" required :max-chars="BATAS_TIKET.subjek" :error="err('subjek')" />
      <FormField
        v-model="form.pesan"
        layout="inline"
        name="pesan"
        label="Pesan"
        type="textarea"
        placeholder="Tulis pesan Anda"
        required
        :hint="`Maksimal ${BATAS_TIKET.pesan.toLocaleString('id-ID')} karakter.`"
        :max-chars="BATAS_TIKET.pesan"
        :error="err('pesan')"
      />
      <div :class="BARIS_FORM_CLASS">
        <span class="mb-1 text-[0.8125rem] font-medium leading-5 text-v5-text sm:mb-0" aria-hidden="true">Lampiran</span>
        <div class="min-w-0">
          <UiFileField :key="kunciBerkas" label="Lampiran (opsional)" label-hidden appearance="tombol" :allowed="[...EKSTENSI_LAMPIRAN]" :disabled="submitting" @change="pilihBerkas" />
          <p v-if="err('arsip')" class="mt-1 text-caption text-danger" role="alert" data-testid="halo-tiket-baru-galat-arsip">{{ err('arsip') }}</p>
        </div>
      </div>
    </form>
    <template #footer="{ tutup }">
      <UiButton variant="secondary" @click="tutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :disabled="submitting" data-testid="halo-tiket-baru-kirim"><Send class="h-4 w-4" aria-hidden="true" /> {{ submitting ? 'Mengirim...' : 'Kirim' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
