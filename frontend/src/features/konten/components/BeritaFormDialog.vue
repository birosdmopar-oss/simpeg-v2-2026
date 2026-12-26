<script setup lang="ts">
/**
 * Form tambah/ubah berita (role 1 dan 3; PRD Fase 7 v2.0 §5.5, Q7-07/10): judul, kategori, isi (editor teks sederhana →
 * HTML terbatas, server membersihkan ulang), tanggal terbit, dan target. Berita buatan role 3 masuk status menunggu
 * persetujuan role 1 (diberi tahu di deskripsi). Validasi di sini untuk UX; yang mengikat di server.
 *
 * CR-341 (V5 Fase 7, B-03 Dialog Tambah `3021:190189` / `3021:190384`): `UiFormDialog` satu kolom, footer Batal + Simpan.
 */
import { CircleAlert, Save } from 'lucide-vue-next'
import { computed, reactive, ref, useId, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import { FORM_INLINE_ALERT_CLASS } from '@/shared/components/formLayout'
import { fokusGalat, useGalatForm } from '@/shared/composables/useGalatForm'
import type { SelectOption } from '@/shared/ui'
import { UiContentSkeleton, UiFileField, UiNotice, UiTeksSederhana } from '@/shared/ui'
import UiButton from '@/shared/ui/UiButton.vue'
import UiFormDialog from '@/shared/ui/UiFormDialog.vue'
import UiTextField from '@/shared/ui/UiTextField.vue'

import { beritaKelolaService } from '../services/kelolaTeks.service'
import type { BeritaForm, BeritaKelolaRow, LampiranBerita } from '../types'
import GambarKonten from './GambarKonten.vue'

const props = defineProps<{
  open: boolean
  row: BeritaKelolaRow | null
  opsiKategori: SelectOption[]
  opsiUnitSatker: SelectOption[]
  /** Role 3: berita menunggu persetujuan. */
  perluPersetujuan?: boolean
}>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [row: BeritaKelolaRow] }>()
const formId = `berita-form-${useId()}`

const isEdit = computed(() => props.row !== null)
const LAMPIRAN_EKSTENSI = ['jpg', 'jpeg', 'png', 'gif', 'pdf']
const GAMBAR_EKSTENSI = ['jpg', 'jpeg', 'png', 'gif']
const GAMBAR_SYARAT = 'JPG, JPEG, PNG, atau GIF, sisi 200–4000 px. Tampil di Beranda, daftar berita, dan halaman berita.'

const kosong = (): BeritaForm => ({ judul: '', id_kategori: '', isi: '', publish_at: '', publish_jam: '', target: '', keterangan_gambar: '' })
const KETERANGAN_MAKS = 255
const lampiran = ref<File | null>(null)
const lampiranLama = ref<LampiranBerita | null>(null)
const gambar = ref<File | null>(null)
const gambarLama = ref<string | null>(null)
const form = reactive<BeritaForm>(kosong())
const memuatDetail = ref(false)
/** CR-401: detail gagal dimuat → Simpan ditahan supaya berita tersimpan tidak tertimpa isian kosong. */
const detailGagal = ref(false)
/** CR-401: hanya jawaban pembukaan form terakhir yang dipakai. */
let urutanDetail = 0
const submitting = ref(false)
const submitted = ref(false)
const formError = ref('')
const serverErrors = ref<Record<string, string>>({})

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({ galat: serverErrors, umum: formError, isian: () => ({ ...form, lampiran: lampiran.value, gambar: gambar.value }) })

watch(
  () => [props.open, props.row] as const,
  async ([open, row]) => {
    const urutan = ++urutanDetail
    memuatDetail.value = false
    detailGagal.value = false
    if (!open) return
    submitted.value = false
    formError.value = ''
    serverErrors.value = {}
    Object.assign(form, kosong())
    lampiran.value = null
    lampiranLama.value = null
    gambar.value = null
    gambarLama.value = null
    if (!row) return
    memuatDetail.value = true
    try {
      const d = await beritaKelolaService.detail(row.id)
      if (urutan !== urutanDetail) return
      Object.assign(form, d.form)
      lampiranLama.value = d.lampiran
      gambarLama.value = d.gambarUrl
    } catch (e) {
      if (urutan !== urutanDetail) return
      detailGagal.value = true
      formError.value = `${isApiError(e) ? e.message : 'Gagal memuat berita.'} Simpan ditahan. Tutup lalu buka kembali form ini.`
    } finally {
      if (urutan === urutanDetail) memuatDetail.value = false
    }
  },
  { immediate: true },
)

const errors = computed(() => {
  const e: Record<string, string> = {}
  if (form.judul.trim() === '') e.judul = 'Judul wajib diisi.'
  if (form.id_kategori === '') e.id_kategori = 'Kategori wajib dipilih.'
  if (form.isi.trim() === '') e.isi = 'Isi berita wajib diisi.'
  if (form.publish_at === '') e.publish_at = 'Tanggal terbit wajib diisi.'
  if (form.publish_jam === '') e.publish_jam = 'Jam terbit wajib diisi.'
  if (form.target === '') e.target = 'Target wajib dipilih.'
  if (form.keterangan_gambar.trim().length > KETERANGAN_MAKS) e.keterangan_gambar = `Keterangan gambar maksimal ${KETERANGAN_MAKS} karakter.`
  return e
})

function err(f: string): string | undefined {
  return serverErrors.value[f] ?? (submitted.value ? errors.value[f] : undefined)
}

async function onSubmit(): Promise<void> {
  if (memuatDetail.value || detailGagal.value) return
  submitted.value = true
  formError.value = ''
  serverErrors.value = {}
  if (Object.keys(errors.value).length > 0) return void fokusGalat()
  if (submitting.value) return
  submitting.value = true
  try {
    const saved = props.row ? await beritaKelolaService.update(props.row.id, form, lampiran.value, gambar.value) : await beritaKelolaService.create(form, lampiran.value, gambar.value)
    emit('saved', saved)
    emit('update:open', false)
  } catch (e) {
    if (isApiError(e) && e.errors) serverErrors.value = Object.fromEntries(Object.entries(e.errors).map(([f, m]) => [f, m[0]]))
    formError.value = isApiError(e) ? e.message : 'Terjadi kesalahan. Silakan coba lagi.'
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="isEdit ? 'Ubah Berita' : 'Tambah Berita'"
    :description="perluPersetujuan && row?.status === '2' ? 'Berita ini ditolak. Menyimpan perubahan akan mengajukannya ulang untuk disetujui admin.' : perluPersetujuan ? row?.status === '1' ? 'Berita ini sudah disetujui. Perubahan langsung berlaku.' : 'Berita akan menunggu persetujuan admin sebelum tampil.' : 'Berita tampil ke pegawai yang masuk target setelah tanggal terbit.'"
    size="md"
    :tahan="submitting"
    testid="berita-form-dialog"
    @update:open="emit('update:open', $event)"
  >
        <UiContentSkeleton v-if="memuatDetail" varian="form" class="py-6" label="Memuat berita" data-testid="berita-form-memuat" />
        <form v-else :id="formId" class="flex flex-col gap-4" novalidate data-testid="berita-form" @submit.prevent="onSubmit">
          <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert">{{ formError }}</p>
          <UiNotice v-if="row?.alasan" tone="danger" data-testid="berita-form-alasan">Alasan ditolak: {{ row.alasan }}</UiNotice>

          <FormField v-model="form.judul" name="judul" label="Judul" required :error="err('judul')" />
          <FormField
            v-model="form.id_kategori"
            name="id_kategori"
            label="Kategori"
            type="select"
            required
            placeholder="Pilih kategori"
            :options="opsiKategori.map((o) => ({ value: o.value, label: o.label }))"
            :error="err('id_kategori')"
          />
          <FormField v-model="form.publish_at" name="publish_at" label="Tanggal Terbit" type="date" required :error="err('publish_at')" />
          <UiTextField
            v-model="form.publish_jam"
            type="time"
            label="Jam Terbit (WIB)"
            name="publish_jam"
            required
            :state="err('publish_jam') ? 'error' : 'default'"
            :help-text="err('publish_jam')"
          />

          <div>
            <UiTeksSederhana v-model="form.isi" label="Isi berita" placeholder="Tulis isi berita di sini. Pilih teks lalu klik tombol di atas untuk memformat." required :invalid="submitted && !!errors.isi" :disabled="submitting" />
            <p v-if="err('isi')" class="mt-1 flex items-start gap-1 text-[0.8125rem] leading-5 text-danger-strong" role="alert">
              <CircleAlert class="mt-[0.1875rem] h-3.5 w-3.5 shrink-0" aria-hidden="true" /><span>{{ err('isi') }}</span>
            </p>
          </div>

          <FormField
            v-model="form.target"
            name="target"
            label="Target"
            type="select"
            required
            placeholder="Pilih target"
           
            hint="Seluruh kementerian, satu unit, atau satu satker."
            :options="opsiUnitSatker.map((o) => ({ value: o.value, label: o.label }))"
            :error="err('target')"
          />

          <div>
            <GambarKonten v-if="gambarLama && !gambar" :path="gambarLama" alt="Gambar berita saat ini" class="mb-2 max-h-40 w-full rounded-v5-lg object-cover" />
            <UiFileField
              label="Gambar (opsional)"
              :allowed="GAMBAR_EKSTENSI"
              :hint="gambarLama ? `Pilih berkas baru untuk mengganti gambar. ${GAMBAR_SYARAT}` : GAMBAR_SYARAT"
              :disabled="submitting"
              :error="err('gambar')"
              data-testid="berita-form-gambar"
              @change="gambar = $event"
            />
          </div>
          <FormField
            v-if="gambar || gambarLama"
            v-model="form.keterangan_gambar"
            name="keterangan_gambar"
            label="Keterangan Gambar (opsional)"
            hint="Tampil di bawah gambar pada halaman berita."
            :error="err('keterangan_gambar')"
          />

          <div>
            <UiFileField
              label="Lampiran (opsional)"
              :allowed="LAMPIRAN_EKSTENSI"
              :hint="lampiranLama ? `Lampiran saat ini: ${lampiranLama.nama}. Pilih berkas baru untuk menggantinya.` : 'JPG, JPEG, PNG, GIF, atau PDF'"
              :disabled="submitting"
              :error="err('lampiran')"
              @change="lampiran = $event"
            />
          </div>
        </form>
    <template #footer="{ tutup }">
      <UiButton variant="secondary" data-testid="berita-form-batal" @click="tutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :disabled="submitting || memuatDetail || detailGagal" data-testid="berita-form-simpan"><Save class="h-4 w-4" aria-hidden="true" /> {{ submitting ? 'Menyimpan...' : 'Simpan' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
