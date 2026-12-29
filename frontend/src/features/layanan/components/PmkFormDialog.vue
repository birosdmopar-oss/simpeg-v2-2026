<script setup lang="ts">
/**
 * Form pengajuan / ubah PMK (PRD §6.9, §6.11.1). Jenis dan batas tanggal dari `GET pmk/opsi`; masa kerja (`mker_th`,
 * `mker_bl`) dari kalkulator server `POST pmk/hitung-mker` (debounce 300 ms) dan dikirim apa adanya — FE tidak menghitung.
 * Empat berkas (kontrak, paklaring, surat PHK, slip gaji; 2 MB, jpg/jpeg/png/gif/pdf): wajib saat tambah, atau saat ubah
 * bila kolomnya belum berisi (server yang menegakkan). Role 1: memilih pegawai (pencarian server) lalu `pmk/opsi?nip=`.
 * Galat 422 per kolom.
 *
 * CR-252 (V5 Fase 4, Figma H-05, H-11, H-12): kerangka `UiFormDialog size="lg"` (footer Batal + Simpan), isian V5,
 * unggahan `UiFileField appearance="dropzone"`, kartu masa kerja V5. Isian, label, urutan, dan pesan tetap seperti main;
 * galat periode tumpang tindih dan berkas > 2 MB tetap INLINE di kolomnya (putusan D-7), bukan banner.
 */
import { batasUnggahMb } from '@/shared/batasUnggah'
import { computed, reactive, ref, watch } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { describeApiError, pesanGalatPermintaan, splitValidationErrors } from '@/features/kepegawaian/services/apiErrors'
import { FORM_GRID_CLASS, FORM_WIDE_CLASS } from '@/shared/components/formLayout'
import { fokusGalat, useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiContentSkeleton, UiFileField, UiFormDialog, UiNotice, UiSelect, UiTextField } from '@/shared/ui'
import { formatTanggalIndonesia } from '@/shared/utils/dateTime'

import { useHitungMker } from '../composables/useHitungMker'
import { KOLOM_BERKAS_PMK, pmkService } from '../services/pmk.service'
import type { KolomBerkasPmk, PmkIsian, PmkItem, PmkOpsi } from '../types'

import PegawaiPicker from './PegawaiPicker.vue'

const props = defineProps<{ open: boolean; row: PmkItem | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [row: PmkItem] }>()

const KOLOM = ['nip', 'jenis_pmk', 'instansi', 'tgl_awal', 'tgl_akhir', 'mker_th', 'mker_bl', ...KOLOM_BERKAS_PMK]
const BERKAS = { allowed: ['jpg', 'jpeg', 'png', 'gif', 'pdf'] } as const
const LABEL_BAWAAN: Record<string, string> = {
  file_kontrak: 'Surat Kontrak Kerja',
  file_paklaring: 'Surat Paklaring',
  file_surat_phk: 'Surat PHK',
  file_slip_gaji: 'Slip Gaji',
}

const auth = useAuthStore()
const admin = computed(() => auth.role === Role.SUPER_ADMIN)
const edit = computed(() => props.row !== null)

const opsi = ref<PmkOpsi | null>(null)
const memuatOpsi = ref(false)
const isian = reactive({ nip: '', jenis_pmk: '', instansi: '', tgl_awal: '', tgl_akhir: '' })
const berkas = ref<Partial<Record<KolomBerkasPmk, File>>>({})
const kunciBerkas = ref(0)
const errors = ref<Record<string, string>>({})
const umum = ref('')
const busy = ref(false)

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum,
  isian: () => ({ ...isian, ...berkas.value }),
  ikut: { tgl_awal: ['tgl_akhir', 'mker_th', 'mker_bl'], tgl_akhir: ['tgl_awal', 'mker_th', 'mker_bl'] },
})

const aktifKalkulator = computed(() => props.open && opsi.value !== null)
const kalkulator = useHitungMker(isian, aktifKalkulator)

const jenisOpsi = computed(() => (opsi.value?.jenis_pmk ?? []).map((j) => ({ value: j, label: j })))
const bisaDiisi = computed(() => opsi.value !== null && (opsi.value.can_create || edit.value))
const labelBerkas = (kolom: string): string => opsi.value?.berkas[kolom] ?? LABEL_BAWAAN[kolom] ?? kolom
const sudahAda = (kolom: KolomBerkasPmk): boolean => props.row?.berkas[kolom] === true

function reset(): void {
  opsi.value = null
  errors.value = {}
  umum.value = ''
  berkas.value = {}
  kunciBerkas.value++
  Object.assign(isian, { nip: '', jenis_pmk: '', instansi: '', tgl_awal: '', tgl_akhir: '' })
}

/** CR-396 (O-75): jawaban untuk pegawai atau dialog yang sudah berganti dibuang (pola form Cuti). */
let urutOpsi = 0

async function muatOpsi(nip?: string): Promise<void> {
  const saya = ++urutOpsi
  memuatOpsi.value = true
  umum.value = ''
  try {
    const o = await pmkService.opsi(nip)
    if (saya !== urutOpsi) return
    opsi.value = o
  } catch (e) {
    if (saya !== urutOpsi) return
    opsi.value = null
    umum.value = pesanGalatPermintaan(e)
  } finally {
    if (saya === urutOpsi) memuatOpsi.value = false
  }
}

watch(
  () => props.open,
  async (open) => {
    urutOpsi++
    memuatOpsi.value = false
    if (!open) return
    reset()
    const r = props.row
    if (r) {
      Object.assign(isian, { nip: r.nip, jenis_pmk: r.jenis_pmk, instansi: r.instansi, tgl_awal: r.tgl_awal, tgl_akhir: r.tgl_akhir })
      await muatOpsi(admin.value ? r.nip : undefined)
    } else if (!admin.value) {
      await muatOpsi()
    }
  },
  { immediate: true },
)

function onPilihPegawai(nip: string): void {
  isian.nip = nip
  opsi.value = null
  urutOpsi++
  memuatOpsi.value = false
  if (nip !== '') void muatOpsi(nip)
}

function pilihBerkas(kolom: KolomBerkasPmk, file: File | null): void {
  const baru = { ...berkas.value }
  if (file) baru[kolom] = file
  else delete baru[kolom]
  berkas.value = baru
}

async function simpan(): Promise<void> {
  busy.value = true
  errors.value = {}
  umum.value = ''
  // CR-362: masa kerja harus hasil hitungan tanggal terbaru; galatnya tampil di kolom tanggal atau kartu masa kerja.
  if (!(await kalkulator.pastikan())) {
    busy.value = false
    void fokusGalat()
    return
  }
  const data: PmkIsian = {
    jenis_pmk: isian.jenis_pmk,
    instansi: isian.instansi,
    tgl_awal: isian.tgl_awal,
    tgl_akhir: isian.tgl_akhir,
    mker_th: String(kalkulator.hasil.value?.mker_th ?? ''),
    mker_bl: String(kalkulator.hasil.value?.mker_bl ?? ''),
  }
  if (admin.value) data.nip = isian.nip.trim()
  try {
    const item = props.row ? await pmkService.update(props.row.id, data, berkas.value) : await pmkService.create(data, berkas.value)
    emit('saved', item)
    emit('update:open', false)
  } catch (e) {
    const v = splitValidationErrors(e, KOLOM)
    errors.value = v.fields
    umum.value = v.general.length ? v.general.join(' ') : Object.keys(v.fields).length ? '' : describeApiError(e).message
  } finally {
    busy.value = false
  }
}

function tutup(): void {
  if (!busy.value) emit('update:open', false)
}

const state = (k: string): 'default' | 'error' => (errors.value[k] || kalkulator.galat.value[k] ? 'error' : 'default')
const pesan = (k: string): string | undefined => errors.value[k] || kalkulator.galat.value[k] || undefined
</script>

<template>
  <UiFormDialog
    :tahan="busy"
    :open="open"
    :title="`${edit ? 'Ubah' : 'Ajukan'} PMK`"
    description="Masa kerja dihitung oleh sistem dari tanggal awal dan akhir; validasi akhir tetap pada server saat disimpan."
    size="lg"
    testid="pmk-form-dialog"
    @update:open="(v) => (v ? emit('update:open', true) : tutup())"
  >
    <UiContentSkeleton v-if="memuatOpsi && !(admin && !edit)" varian="form" class="py-6" data-testid="pmk-form-memuat" />

    <form v-else id="pmk-form" :class="FORM_GRID_CLASS" novalidate data-testid="pmk-form" @submit.prevent="simpan">
      <UiNotice v-if="umum" appearance="v5" tone="danger" :class="FORM_WIDE_CLASS" data-testid="pmk-form-error">{{ umum }}</UiNotice>

      <PegawaiPicker v-if="admin && !edit" :class="FORM_WIDE_CLASS" :nip="isian.nip" :error="errors.nip" @pilih="onPilihPegawai" />
      <UiNotice v-if="opsi && !bisaDiisi" appearance="v5" tone="warning" :class="FORM_WIDE_CLASS" data-testid="pmk-tidak-bisa">PMK hanya dapat diajukan oleh PNS.</UiNotice>
      <UiNotice v-if="opsi && opsi.tmt_cpns" appearance="v5" tone="info" :class="FORM_WIDE_CLASS" data-testid="pmk-tmt-cpns">
        TMT CPNS: {{ formatTanggalIndonesia(opsi.tmt_cpns) }}. Tanggal awal PMK harus sebelum TMT CPNS.
      </UiNotice>

      <!-- CR-389 (U-49): pemilih pegawai tetap terpasang selama opsi dimuat, jadi nama yang dipilih tidak hilang. -->
      <UiContentSkeleton v-if="memuatOpsi" varian="form" :class="FORM_WIDE_CLASS" data-testid="pmk-form-memuat" />
      <template v-if="opsi && bisaDiisi">
        <UiSelect
          v-model="isian.jenis_pmk"
          label="Jenis PMK"
          placeholder="Pilih jenis..."
          :options="jenisOpsi"
          required
          :state="state('jenis_pmk')"
          :help-text="pesan('jenis_pmk')"
          data-testid="pmk-jenis"
        />
        <UiTextField v-model="isian.instansi" label="Instansi" appearance="v5" required :state="state('instansi')" :help-text="pesan('instansi')" data-testid="pmk-instansi" />
        <!-- D-7: galat periode tumpang tindih tetap inline di Tanggal Mulai (`tgl_awal`) dengan pesan server/legacy. -->
        <UiTextField
          v-model="isian.tgl_awal"
          type="date"
          label="Tanggal Mulai"
          appearance="v5"
          required
          :max="opsi.tgl_awal_maks ?? undefined"
          :state="state('tgl_awal')"
          :help-text="pesan('tgl_awal')"
          data-testid="pmk-tgl-awal"
        />
        <UiTextField
          v-model="isian.tgl_akhir"
          type="date"
          label="Tanggal Akhir"
          appearance="v5"
          required
          :state="state('tgl_akhir')"
          :help-text="pesan('tgl_akhir')"
          data-testid="pmk-tgl-akhir"
        />

        <div :class="FORM_WIDE_CLASS" class="rounded-v5-lg border border-v5-border-subtle bg-white p-5 text-[0.8125rem] leading-5" aria-live="polite" data-testid="pmk-kalkulator">
          <p v-if="kalkulator.memuat.value && !kalkulator.hasil.value" class="text-v5-text-muted">Menghitung…</p>
          <p v-else-if="!kalkulator.hasil.value && !kalkulator.galatUmum.value" class="text-v5-text-muted">
            Isi tanggal awal dan akhir untuk melihat masa kerja.
          </p>
          <UiNotice v-if="kalkulator.galatUmum.value" appearance="v5" tone="warning" data-testid="pmk-kalkulator-galat">{{ kalkulator.galatUmum.value }}</UiNotice>
          <dl v-if="kalkulator.hasil.value" class="grid grid-cols-2 gap-4">
            <div><dt class="text-v5-text-secondary">Masa Kerja (Tahun)</dt><dd class="mt-0.5 text-[0.9375rem] font-semibold tabular-nums text-v5-text" data-testid="pmk-mker-th">{{ kalkulator.hasil.value.mker_th }}</dd></div>
            <div><dt class="text-v5-text-secondary">Masa Kerja (Bulan)</dt><dd class="mt-0.5 text-[0.9375rem] font-semibold tabular-nums text-v5-text" data-testid="pmk-mker-bl">{{ kalkulator.hasil.value.mker_bl }}</dd></div>
          </dl>
          <UiNotice v-if="kalkulator.hasil.value?.peringatan" appearance="v5" tone="warning" class="mt-3" data-testid="pmk-peringatan">{{ kalkulator.hasil.value.peringatan }}</UiNotice>
          <span v-if="errors.mker_th || errors.mker_bl" role="alert" class="mt-1 block text-caption text-danger">{{ errors.mker_th || errors.mker_bl }}</span>
        </div>

        <!-- R2: judul grup hanya di mode Ajukan; di mode Ubah berkas yang sudah ada tidak wajib. -->
        <h3 v-if="!edit" :class="FORM_WIDE_CLASS" class="text-[0.875rem] font-semibold leading-5 text-v5-text" data-testid="pmk-berkas-judul-grup">Berkas Wajib (maks. {{ batasUnggahMb }} MB)</h3>
        <!-- D-7: berkas > 2 MB ditolak inline di kolomnya (pesan UiFileField / server), bukan banner. -->
        <div v-for="kolom in KOLOM_BERKAS_PMK" :key="`${kolom}-${kunciBerkas}`" :data-testid="`pmk-berkas-${kolom}`">
          <UiFileField
            :label="sudahAda(kolom) ? labelBerkas(kolom) : `${labelBerkas(kolom)} *`"
            :allowed="[...BERKAS.allowed]"
            :hint="sudahAda(kolom) ? 'Sudah ada; unggah untuk mengganti.' : 'Wajib.'"
            appearance="dropzone"
            :error="errors[kolom]"
            @change="(f) => pilihBerkas(kolom, f)"
          />
        </div>
      </template>
    </form>

    <template #footer="{ tutup: mintaTutup }">
      <UiButton type="button" appearance="soft" variant="secondary" :disabled="busy" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" form="pmk-form" :loading="busy" :disabled="!bisaDiisi || memuatOpsi" data-testid="pmk-simpan">Simpan</UiButton>
    </template>
  </UiFormDialog>
</template>
