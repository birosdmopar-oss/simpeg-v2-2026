<script setup lang="ts">
/**
 * Form tambah/ubah QnA (PRD Fase 8 v1.1 §7.10.4, F8-41/F8-49; `dev:V/form_qna.php`): kategori wajib (status 1), tag ganda
 * (tag aktif), "Opsi Alternatif" Ya/Tidak (petunjuk "Maks. 3 QnA unggulan" tidak ditegakkan, A15), status 1/2 saat ubah,
 * pertanyaan wajib, jawaban HTML wajib + pratinjau `SafeHtml` (field `html` `FormField`, pola FAQ). Ubah mengganti seluruh set
 * tag. Status induk (F8-49): kategori Tidak Aktif boleh dipertahankan; kategori Dihapus harus diganti (BE 422); tag Tidak Aktif
 * terpasang tetap terpilih sampai dilepas; tag Dihapus tidak tampil dan tidak dikirim.
 * CR-371: dialog V5 (`UiFormDialog`, label kiri).
 */
import { RotateCw, Save } from 'lucide-vue-next'
import { computed, reactive, ref, useId, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import FormField from '@/shared/components/FormField.vue'
import { FORM_INLINE_ALERT_CLASS, FORM_INLINE_CLASS } from '@/shared/components/formLayout'
import { fokusGalat, useGalatForm } from '@/shared/composables/useGalatForm'
import { type OpsiPilihBanyak, UiButton, UiFormDialog, UiNotice, UiPilihBanyak, UiRadioGroup, UiContentSkeleton } from '@/shared/ui'
import { galatPerKolom } from '@/shared/utils/galatKolom'

import { BARIS_FORM_CLASS } from '../../../tampilan'
import { qnaChatbotService } from '../../services/chatbot.service'
import type { OpsiQna, QnaDetail, QnaRow, RujukanBerstatus, StatusUbah } from '../../types'

const props = withDefaults(
  defineProps<{ open: boolean; row: QnaRow | null; opsi: OpsiQna; opsiSiap?: boolean; opsiGalat?: string; opsiMemuat?: boolean }>(),
  { opsiSiap: true, opsiGalat: '', opsiMemuat: false },
)
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: []; 'muat-ulang-opsi': [] }>()

const YA_TIDAK = [
  { value: '0', label: 'Tidak' },
  { value: '1', label: 'Ya' },
]
const STATUS = [
  { value: '1', label: 'Aktif' },
  { value: '2', label: 'Tidak Aktif' },
]

const isEdit = computed(() => props.row !== null)
const formId = `${useId()}-form`
const form = reactive({ id_kategori: '', tag: [] as number[], fallback: '0', status: '1', pertanyaan: '', jawaban: '' })
const kategoriAwal = ref<RujukanBerstatus | null>(null)
const tagAwal = ref<RujukanBerstatus[]>([])
const memuatDetail = ref(false)
/** CR-377: detail gagal dimuat → Simpan ditahan supaya tag dan status tersimpan tidak tertimpa nilai awal. */
const detailGagal = ref(false)
/** CR-377: hanya jawaban pembukaan form terakhir yang dipakai. */
let urutanDetail = 0
const submitting = ref(false)
const submitted = ref(false)
const formError = ref('')
const serverErrors = ref<Record<string, string>>({})

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({ galat: serverErrors, umum: formError, isian: () => ({ ...form }) })

function isiDari(d: QnaDetail | null): void {
  kategoriAwal.value = d?.kategori ?? null
  tagAwal.value = d?.tag ?? []
  form.id_kategori = d?.kategori ? String(d.kategori.id) : ''
  form.tag = (d?.tag ?? []).filter((t) => t.status !== 10).map((t) => t.id)
  form.fallback = d?.is_fallback_option ? '1' : '0'
  form.status = d?.status === 2 ? '2' : '1'
  form.pertanyaan = d?.pertanyaan ?? ''
  form.jawaban = d?.jawaban ?? ''
}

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
    isiDari(null)
    if (row === null) return
    memuatDetail.value = true
    try {
      const d = await qnaChatbotService.detail(row.id)
      if (urutan === urutanDetail) isiDari(d)
    } catch (e) {
      if (urutan !== urutanDetail) return
      detailGagal.value = true
      formError.value = `${isApiError(e) ? e.message : 'Gagal memuat QnA.'} Simpan ditahan. Tutup lalu buka kembali form ini.`
    } finally {
      if (urutan === urutanDetail) memuatDetail.value = false
    }
  },
  { immediate: true },
)

const LABEL_STATUS = { 2: 'Tidak Aktif', 10: 'Dihapus' } as const

/** Opsi kategori: kategori aktif + kategori lama QnA ini bila Tidak Aktif/Dihapus (berpenanda, F8-49c/d). */
const opsiKategori = computed(() => {
  const opsi = props.opsi.kategori.map((k) => ({ value: String(k.id), label: k.judul }))
  const awal = kategoriAwal.value
  if (awal && awal.status !== 1 && !opsi.some((o) => o.value === String(awal.id))) {
    opsi.unshift({ value: String(awal.id), label: `${awal.judul} (${LABEL_STATUS[awal.status]})` })
  }
  return opsi
})

const kategoriDihapus = computed(() => kategoriAwal.value?.status === 10 && form.id_kategori === String(kategoriAwal.value.id))
const kategoriTidakAktif = computed(() => kategoriAwal.value?.status === 2 && form.id_kategori === String(kategoriAwal.value.id))

/** Opsi tag: tag aktif + tag Tidak Aktif yang sudah terpasang (berbadge); tag Dihapus tidak tampil (F8-49a/b). */
const TAG_TIDAK_AKTIF = { teks: 'Tidak Aktif', status: 2 } as const
const opsiTag = computed<OpsiPilihBanyak[]>(() => {
  const opsi: OpsiPilihBanyak[] = props.opsi.tag.map((t) => ({ id: t.id, label: t.judul }))
  for (const t of tagAwal.value) {
    // Tag lama yang tidak ada di opsi (Tidak Aktif, atau opsi belum/gagal termuat) tetap tampil dan terpilih (M-2).
    if (t.status !== 10 && !opsi.some((o) => o.id === t.id)) opsi.push({ id: t.id, label: t.judul, ...(t.status === 1 ? {} : { badge: TAG_TIDAK_AKTIF }) })
  }
  return opsi
})

const errors = computed(() => {
  const e: Record<string, string> = {}
  if (form.id_kategori === '') e.id_kategori = 'Kategori wajib dipilih.'
  if (form.pertanyaan.trim() === '') e.pertanyaan = 'Pertanyaan wajib diisi.'
  if (form.jawaban.trim() === '') e.jawaban = 'Jawaban wajib diisi.'
  return e
})

const PETA_GALAT: Record<string, string> = { id_qna_kategori_fk: 'id_kategori', kategori: 'id_kategori', is_fallback_option: 'fallback' }

function err(f: string): string | undefined {
  return serverErrors.value[f] ?? (submitted.value ? errors.value[f] : undefined)
}

async function onSubmit(): Promise<void> {
  if (detailGagal.value) return
  submitted.value = true
  formError.value = ''
  serverErrors.value = {}
  if (Object.keys(errors.value).length > 0) return void fokusGalat()
  if (submitting.value || memuatDetail.value || !props.opsiSiap) return
  submitting.value = true
  try {
    await qnaChatbotService.simpan(props.row?.id ?? null, {
      id_kategori: Number(form.id_kategori),
      // Dikirim apa adanya: tag Dihapus sudah dibuang di isiDari, tag tambahan yang tidak aktif ditolak BE (M-2).
      tag: [...form.tag],
      is_fallback_option: form.fallback === '1',
      status: Number(form.status) as StatusUbah,
      pertanyaan: form.pertanyaan,
      jawaban: form.jawaban,
    })
    emit('saved')
    emit('update:open', false)
  } catch (e) {
    serverErrors.value = galatPerKolom(e, (f) => PETA_GALAT[f] ?? (f.startsWith('tag') ? 'tag' : f))
    const pesan = isApiError(e) ? e.message : 'Terjadi kesalahan. Silakan coba lagi.'
    // CR-134 T-02: pesan yang sudah tampil sebagai galat kolom tidak diulang di notice atas form.
    formError.value = Object.values(serverErrors.value).includes(pesan) ? '' : pesan
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="isEdit ? 'Edit QnA' : 'Tambah QnA'"
    description="Pasangan pertanyaan dan jawaban yang dipakai Vanya."
    size="lg"
    :tahan="submitting"
    testid="chatbot-qna-dialog"
    @update:open="emit('update:open', $event)"
  >
    <UiContentSkeleton v-if="memuatDetail" varian="form" class="py-6" data-testid="chatbot-qna-memuat" />
    <form v-else :id="formId" :class="FORM_INLINE_CLASS" novalidate data-testid="chatbot-qna-form" @submit.prevent="onSubmit">
      <p v-if="formError" :class="FORM_INLINE_ALERT_CLASS" role="alert">{{ formError }}</p>
      <p v-if="!opsiSiap && opsiMemuat" class="text-[0.8125rem] leading-5 text-v5-text-muted" data-testid="chatbot-qna-opsi-memuat">
        Memuat pilihan kategori dan tag... Simpan ditahan sampai pilihan termuat.
      </p>
      <div v-else-if="!opsiSiap" :class="[FORM_INLINE_ALERT_CLASS, 'flex flex-wrap items-center justify-between gap-2']" role="alert" data-testid="chatbot-qna-opsi-galat">
        <span>{{ opsiGalat || 'Pilihan kategori dan tag belum termuat.' }} Simpan ditahan sampai pilihan termuat.</span>
        <UiButton size="sm" variant="secondary" data-testid="chatbot-qna-opsi-muat-ulang" @click="emit('muat-ulang-opsi')"><RotateCw class="h-3.5 w-3.5" aria-hidden="true" /> Muat ulang</UiButton>
      </div>
      <FormField
        v-model="form.id_kategori"
        layout="inline"
        name="id_kategori"
        label="Kategori"
        type="select"
        required
        placeholder="Pilih kategori"
        :options="opsiKategori"
        :error="err('id_kategori')"
      />
      <div :class="BARIS_FORM_CLASS" data-testid="chatbot-qna-fallback">
        <span class="mb-1 text-[0.8125rem] font-medium leading-5 text-v5-text sm:mb-0" aria-hidden="true">Opsi Alternatif</span>
        <div>
          <UiRadioGroup v-model="form.fallback" name="is_fallback_option" label="Opsi Alternatif" label-hidden :options="YA_TIDAK" />
          <p class="mt-1 text-[0.8125rem] leading-5 text-v5-text-muted">Ditampilkan di tombol "Pertanyaan Populer" saat bot tidak paham. Maks. 3 QnA unggulan.</p>
        </div>
      </div>
      <!-- CR-134 T-02: penanda keadaan awal; sesudah submit, galat 422 kategori tampil di field saja (tanpa teks ganda). -->
      <div v-if="(kategoriDihapus || kategoriTidakAktif) && !serverErrors.id_kategori">
        <UiNotice :tone="kategoriDihapus ? 'warning' : 'info'" data-testid="chatbot-qna-kategori-induk">
          {{ kategoriDihapus ? 'Kategori QnA sudah dihapus. Pilih kategori lain.' : 'Kategori QnA ini Tidak Aktif; boleh dipertahankan.' }}
        </UiNotice>
      </div>
      <div>
        <UiPilihBanyak
          v-model="form.tag"
          :opsi="opsiTag"
          legend="Tag"
          label-cari="Cari tag"
          petunjuk="Opsional. Kata kunci tambahan yang ikut dicocokkan mesin NLP."
          teks-kosong="Tidak ada tag yang cocok."
          testid="chatbot-qna-tag"
          :disabled="submitting"
          :error="err('tag')"
        />
      </div>
      <div v-if="isEdit" :class="BARIS_FORM_CLASS" data-testid="chatbot-qna-status">
        <span class="mb-1 text-[0.8125rem] font-medium leading-5 text-v5-text sm:mb-0" aria-hidden="true">Status</span>
        <UiRadioGroup v-model="form.status" name="status" label="Status" label-hidden :options="STATUS" />
      </div>
      <FormField v-model="form.pertanyaan" layout="inline" placeholder="Tulis pertanyaan" name="pertanyaan" label="Pertanyaan" type="textarea" required :error="err('pertanyaan')" />
      <FormField
        v-model="form.jawaban"
        layout="inline"
        name="jawaban"
        label="Jawaban"
        type="html"
        required
        placeholder="<p>Tulis jawaban dalam format HTML...</p>"
        hint="Tag/atribut di luar daftar yang diizinkan dibuang saat disimpan."
        :error="err('jawaban')"
      />
    </form>
    <template #footer="{ tutup }">
      <UiButton variant="secondary" @click="tutup">Batal</UiButton>
      <UiButton type="submit" :form="formId" :disabled="submitting || memuatDetail || detailGagal || !opsiSiap"><Save class="h-4 w-4" aria-hidden="true" /> {{ submitting ? 'Menyimpan...' : 'Simpan' }}</UiButton>
    </template>
  </UiFormDialog>
</template>
