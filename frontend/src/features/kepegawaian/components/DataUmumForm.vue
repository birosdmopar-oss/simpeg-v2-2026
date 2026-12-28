<script setup lang="ts">
/**
 * Form ubah Data Umum (B-03, MAKE-010) tersambung `PUT pegawai/{nip}/biodata`. Isian per role dari `dataUmum.config.ts`
 * (salinan aturan backend), dirender lewat mesin form riwayat (`RiwayatFieldForm`). Foto profil = slot berkas
 * `FOTO_SLOT`, wajib bila pegawai belum punya foto (legacy).
 *
 * Jalur ditentukan backend: Super Admin → langsung tersimpan; role 2/3/6/7 → pengajuan menunggu verifikasi (B-04).
 * - Isian yang hanya boleh diubah Super Admin (nama, gelar, tanggal lahir) tampil READONLY untuk role lain, ikut form
 *   legacy (`views/hr/employee/form.php:147-190`).
 * CR-228 (kunci pengajuan per field): isian yang kelompoknya ada di `detail.kolom_terkunci` (sedang ditinjau admin)
 * dinonaktifkan dengan keterangan sesuai hak ubah langsung dan tetap terkirim bernilai aktif; pemberitahuan "pengajuan
 * sebelumnya akan diganti" dihapus (pengajuan tidak pernah ditimpa lagi). `errors` 422 memakai KUNCI KELOMPOK backend
 * (`tempat_lahir`, `agama`, …) → dipetakan ke isian form (`kunciPengajuan.ts`); `errors.biodata` (`tanpa_perubahan`) dan kunci
 * lain masuk galat umum; `errors.foto` ditampilkan di isian foto (bila slot foto tidak tampil → galat umum).
 * K5: Super Admin TIDAK lagi menolak pengajuan aktif saat menyimpan langsung (isian yang sedang diajukan → 422
 * `field_sedang_diajukan`). Notice menjelaskan isian yang dikunci dan bahwa isian lain tersimpan langsung.
 *
 * CR-230 (P1-a Kelola Data V5, Figma 2431:25546 / 2508:222045 / 2435:26705): isian V5 (`RiwayatFieldForm appearance="v5"`,
 * Jenis Kelamin & Status Pernikahan sebagai radio, foto = dropzone), banner galat berjudul. Jalur pengajuan (P-15) kini
 * dikonfirmasi dulu ("Ajukan perubahan data?"). Jalur langsung Super Admin langsung mengirim.
 *
 * CR-239 (P1-b, P-15; Figma 2435:26069): isian terkunci memakai `UiFieldMarker` (pil "Sedang ditinjau admin" /
 * "Sedang diajukan pegawai") menggantikan keterangan polos; foto terkunci = label foto + penanda. P-15: simpan langsung
 * Super Admin juga dikonfirmasi dulu (teks dialog = usulan CR-239, menunggu izin Horii). P-2: Ajukan Ulang tetap dari
 * data aktif (`dataUmumInitial`), tidak berubah.
 */
import { computed, ref } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiFieldMarker, UiNotice, UiTextField } from '@/shared/ui'

import { dataUmumFields, dataUmumInitial, FOTO_SLOT, fotoLampiran } from '../dataUmum.config'
import RiwayatFieldForm from '../riwayat/RiwayatFieldForm.vue'
import type { BerkasMap } from '../riwayat/riwayat.service'
import { KETERANGAN_DIAJUKAN, KETERANGAN_DITINJAU, pecahGalatKelompok, petaKunci } from '../kunciPengajuan'
import { describeApiError, type RiwayatValidationErrors } from '../services/apiErrors'
import { pegawaiService } from '../services/pegawai.service'
import type { BiodataResult, PegawaiDetail } from '../types'

const props = defineProps<{ detail: PegawaiDetail }>()
const emit = defineEmits<{ saved: [result: BiodataResult]; cancel: [] }>()

const auth = useAuthStore()

const fields = computed(() => dataUmumFields(auth.role, props.detail.punya_akun !== false))
const initial = computed(() => dataUmumInitial(props.detail, props.detail.email, fields.value))
const langsung = computed(() => props.detail.aksi.ubah_langsung)
const keteranganKunci = computed(() => langsung.value ? KETERANGAN_DIAJUKAN : KETERANGAN_DITINJAU)
/** CR-228: isian terkunci (nama isian → keterangan); foto terkunci → dropzone diganti keterangan. */
const terkunci = computed(() =>
  petaKunci(
    props.detail.kolom_terkunci,
    fields.value.map((f) => f.name),
    keteranganKunci.value,
  ),
)
const fotoTerkunci = computed(() => (props.detail.kolom_terkunci ?? []).includes('foto'))
const lampiran = computed(() => (fotoTerkunci.value ? [] : [fotoLampiran()]))
const tersimpan = computed(() => ({ [FOTO_SLOT]: props.detail.ada_foto ? 1 : 0 }))
const labelFoto = fotoLampiran().label

const menunggu = computed(() => props.detail.pengajuan?.flag_update === 1)

/** Isian Super Admin yang tampil readonly bagi role lain (form legacy). */
const readonlyFields = computed(() => {
  if (langsung.value) return []
  const d = props.detail
  return [
    { key: 'nama', label: 'Nama', value: d.nama },
    { key: 'glr_awal', label: 'Gelar Depan', value: d.glr_awal ?? '' },
    { key: 'glr_akhir', label: 'Gelar Belakang', value: d.glr_akhir ?? '' },
    { key: 'tgl_lahir', label: 'Tanggal Lahir', value: d.tgl_lahir },
  ]
})

const busy = ref(false)
const serverErrors = ref<RiwayatValidationErrors | null>(null)
/** CR-230 (P-15): konfirmasi sebelum mengajukan (jalur pengajuan). */
const ajukanOpen = ref(false)
/** CR-239 (P-15): konfirmasi sebelum menyimpan langsung (Super Admin). */
const simpanOpen = ref(false)
let tertunda: { values: Record<string, string>; berkas: BerkasMap } | null = null

function onSubmit(values: Record<string, string>, berkas: BerkasMap): void {
  tertunda = { values, berkas }
  if (langsung.value) simpanOpen.value = true
  else ajukanOpen.value = true
}

function onConfirm(): void {
  ajukanOpen.value = false
  simpanOpen.value = false
  const kirimIni = tertunda
  tertunda = null
  if (kirimIni) void kirim(kirimIni.values, kirimIni.berkas)
}

/** Batal/Esc: isian tertunda dibuang. Ditunda ke akhir event karena radix menutup dialog sebelum `confirm` (CR-231). */
function tutupKonfirmasi(dialog: 'ajukan' | 'simpan', v: boolean): void {
  if (dialog === 'ajukan') ajukanOpen.value = v
  else simpanOpen.value = v
  if (!v)
    setTimeout(() => {
      if (!ajukanOpen.value && !simpanOpen.value) tertunda = null
    }, 0)
}

async function kirim(values: Record<string, string>, berkas: BerkasMap): Promise<void> {
  busy.value = true
  serverErrors.value = null
  try {
    const result = await pegawaiService.updateBiodata(props.detail.nip, values, berkas[FOTO_SLOT] ?? null)
    emit('saved', result)
  } catch (error) {
    const failure = describeApiError(error)
    const errors = isApiError(error) && error.status === 422 ? (error.errors ?? {}) : {}
    const pertama = Object.fromEntries(Object.entries(errors).flatMap(([k, v]) => (v?.[0] ? [[k, v[0]]] : [])))
    const fotoError = pertama.foto
    // Slot foto tidak tampil saat foto terkunci → galatnya masuk galat umum supaya tidak hilang.
    const fotoUmum = fotoError && fotoTerkunci.value ? [fotoError] : []
    const tanpaFoto = Object.fromEntries(Object.entries(pertama).filter(([k]) => k !== 'foto'))
    const pecah = pecahGalatKelompok(tanpaFoto, fields.value.map((f) => f.name))
    serverErrors.value = {
      fields: pecah.fields,
      berkas: fotoError && !fotoTerkunci.value ? { [FOTO_SLOT]: fotoError } : {},
      general: failure.kind === 'validation' ? [...pecah.general, ...fotoUmum] : [failure.message],
      kind: failure.kind,
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div data-testid="data-umum-form">
    <p class="mb-4 text-[0.8125rem] leading-5 text-v5-text-muted">
      <template v-if="langsung">Perubahan langsung tersimpan ke data pegawai.</template>
      <template v-else>Perubahan diajukan dan berlaku setelah disetujui admin.</template>
      Kolom bertanda (*) wajib diisi.
    </p>

    <UiNotice v-if="langsung && menunggu" tone="warning" class="mb-4" data-testid="data-umum-peringatan-pengajuan">
      Pegawai ini punya pengajuan yang menunggu verifikasi. Isian yang sedang diajukan dikunci; isian lain tersimpan langsung.
    </UiNotice>

    <UiNotice v-if="detail.punya_akun === false" tone="info" class="mb-4" data-testid="data-umum-tanpa-akun">
      Pegawai ini tidak punya akun login, jadi email tidak diisi.
    </UiNotice>

    <div v-if="readonlyFields.length" class="mb-5 grid grid-cols-1 gap-x-6 gap-y-5 md:grid-cols-2" data-testid="data-umum-readonly">
      <UiTextField
        v-for="f in readonlyFields"
        :key="f.key"
        :model-value="f.value"
        :label="f.label"
        :type="f.key === 'tgl_lahir' ? 'date' : 'text'"
        readonly
        appearance="v5"
        help-text="Hanya dapat diubah Super Admin."
        :data-field="f.key"
      />
    </div>

    <div v-if="fotoTerkunci" class="mb-5" data-testid="data-umum-foto-terkunci">
      <p class="mb-1 text-[0.8125rem] leading-5 text-v5-text">{{ labelFoto }}</p>
      <UiFieldMarker :teks="keteranganKunci" testid="data-umum-penanda-foto" />
    </div>

    <RiwayatFieldForm
      :fields="fields"
      :lampiran="lampiran"
      mode="edit"
      :initial="initial"
      :lampiran-tersimpan="tersimpan"
      :server-errors="serverErrors"
      :terkunci="terkunci"
      :busy="busy"
      :submit-label="langsung ? 'Simpan' : 'Ajukan Perubahan'"
      cancel-label="Batal"
      testid="data-umum"
      appearance="v5"
      @submit="onSubmit"
      @cancel="emit('cancel')"
    />

    <ConfirmDialog
      :open="ajukanOpen"
      title="Ajukan perubahan data?"
      description="Perubahan diajukan dan berlaku setelah disetujui admin."
      confirm-label="Ya, ajukan"
      tone="confirmation"
      @update:open="(v) => tutupKonfirmasi('ajukan', v)"
      @confirm="onConfirm"
    />

    <!-- CR-239 (P-15): simpan langsung Super Admin dikonfirmasi. Judul & tombol = USULAN teks (belum disetujui Horii);
         deskripsi = teks yang sudah ada di form ini. -->
    <ConfirmDialog
      :open="simpanOpen"
      title="Simpan perubahan data?"
      description="Perubahan langsung tersimpan ke data pegawai."
      confirm-label="Ya, simpan"
      tone="confirmation"
      @update:open="(v) => tutupKonfirmasi('simpan', v)"
      @confirm="onConfirm"
    />
  </div>
</template>
