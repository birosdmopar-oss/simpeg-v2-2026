<script setup lang="ts">
/**
 * Form ubah Data Umum (B-03, MAKE-010) tersambung `PUT pegawai/{nip}/biodata`. Isian per role dari `dataUmum.config.ts`
 * (salinan aturan backend), dirender lewat mesin form riwayat (`RiwayatFieldForm`). Foto profil = slot berkas
 * `FOTO_SLOT`, wajib bila pegawai belum punya foto (legacy).
 *
 * Jalur ditentukan backend: Super Admin → langsung tersimpan; role 2/3/6/7 → pengajuan menunggu verifikasi (B-04).
 * - Isian yang hanya boleh diubah Super Admin (nama, gelar, tanggal lahir) tampil READONLY untuk role lain, ikut form
 *   legacy (`views/hr/employee/form.php:147-190`).
 * - Super Admin + pengajuan pegawai yang masih menunggu: peringatan + ConfirmDialog sebelum simpan, karena backend
 *   menandai pengajuan itu Ditolak (legacy `L_employee.php:410-418`).
 * CR-228 (kunci pengajuan per field): isian yang kelompoknya ada di `detail.kolom_terkunci` (sedang ditinjau admin)
 * dinonaktifkan dengan keterangan "Sedang ditinjau admin" dan tetap terkirim bernilai aktif; pemberitahuan "pengajuan
 * sebelumnya akan diganti" dihapus (pengajuan tidak pernah ditimpa lagi). `errors` 422 memakai KUNCI KELOMPOK backend
 * (`tempat_lahir`, `agama`, …) → dipetakan ke isian form (`kunciPengajuan.ts`); `errors.biodata` (`tanpa_perubahan`) dan kunci
 * lain masuk galat umum; `errors.foto` ditampilkan di isian foto.
 *
 * CR-230 (P1-a Kelola Data V5, Figma 2431:25546 / 2508:222045 / 2435:26705): isian V5 (`RiwayatFieldForm appearance="v5"`,
 * Jenis Kelamin & Status Pernikahan sebagai radio, foto = dropzone), banner galat berjudul. Jalur pengajuan (P-15) kini
 * dikonfirmasi dulu ("Ajukan perubahan data?"); pemberitahuan "pengajuan sebelumnya akan diganti" dipindah ke dalam
 * dialog itu sebagai kotak peringatan (perilaku sama). Jalur langsung Super Admin tetap seperti main.
 */
import { computed, ref } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiNotice, UiTextField } from '@/shared/ui'

import { dataUmumFields, dataUmumInitial, FOTO_SLOT, fotoLampiran } from '../dataUmum.config'
import RiwayatFieldForm from '../riwayat/RiwayatFieldForm.vue'
import type { BerkasMap } from '../riwayat/riwayat.service'
import { pecahGalatKelompok, petaKunci } from '../kunciPengajuan'
import { describeApiError, type RiwayatValidationErrors } from '../services/apiErrors'
import { pegawaiService } from '../services/pegawai.service'
import type { BiodataResult, PegawaiDetail } from '../types'

const props = defineProps<{ detail: PegawaiDetail }>()
const emit = defineEmits<{ saved: [result: BiodataResult]; cancel: [] }>()

const auth = useAuthStore()

const fields = computed(() => dataUmumFields(auth.role))
const initial = computed(() => dataUmumInitial(props.detail, props.detail.email, fields.value))
/** CR-228: isian terkunci (nama isian → keterangan); foto terkunci → dropzone diganti keterangan. */
const terkunci = computed(() =>
  petaKunci(
    props.detail.kolom_terkunci,
    fields.value.map((f) => f.name),
  ),
)
const fotoTerkunci = computed(() => (props.detail.kolom_terkunci ?? []).includes('foto'))
const lampiran = computed(() => (fotoTerkunci.value ? [] : [fotoLampiran()]))
const tersimpan = computed(() => ({ [FOTO_SLOT]: props.detail.ada_foto ? 1 : 0 }))

const langsung = computed(() => props.detail.aksi.ubah_langsung)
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
const confirmOpen = ref(false)
/** CR-230 (P-15): konfirmasi sebelum mengajukan (jalur pengajuan). */
const ajukanOpen = ref(false)
let tertunda: { values: Record<string, string>; berkas: BerkasMap } | null = null

function onSubmit(values: Record<string, string>, berkas: BerkasMap): void {
  if (langsung.value && menunggu.value) {
    tertunda = { values, berkas }
    confirmOpen.value = true
    return
  }
  if (!langsung.value) {
    tertunda = { values, berkas }
    ajukanOpen.value = true
    return
  }
  void kirim(values, berkas)
}

function onConfirm(): void {
  confirmOpen.value = false
  ajukanOpen.value = false
  if (tertunda) void kirim(tertunda.values, tertunda.berkas)
  tertunda = null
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
    const tanpaFoto = Object.fromEntries(Object.entries(pertama).filter(([k]) => k !== 'foto'))
    const pecah = pecahGalatKelompok(tanpaFoto, fields.value.map((f) => f.name))
    serverErrors.value = {
      fields: pecah.fields,
      berkas: fotoError ? { [FOTO_SLOT]: fotoError } : {},
      general: failure.kind === 'validation' ? pecah.general : [failure.message],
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
      Pegawai ini punya pengajuan perubahan data umum yang menunggu verifikasi. Menyimpan perubahan langsung akan menolak
      pengajuan tersebut.
    </UiNotice>

    <div v-if="readonlyFields.length" class="mb-5 grid gap-x-6 gap-y-5 md:grid-cols-2" data-testid="data-umum-readonly">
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

    <UiNotice v-if="fotoTerkunci" tone="info" class="mb-4" data-testid="data-umum-foto-terkunci">
      Foto: sedang ditinjau admin.
    </UiNotice>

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
      :open="confirmOpen"
      title="Tolak pengajuan pegawai?"
      description="Menyimpan akan menolak pengajuan pegawai yang menunggu verifikasi. Lanjutkan?"
      confirm-label="Ya, simpan"
      danger
      @update:open="(v) => (confirmOpen = v)"
      @confirm="onConfirm"
    />

    <ConfirmDialog
      :open="ajukanOpen"
      title="Ajukan perubahan data?"
      description="Perubahan diajukan dan berlaku setelah disetujui admin."
      confirm-label="Ya, ajukan"
      tone="confirmation"
      @update:open="(v) => (ajukanOpen = v)"
      @confirm="onConfirm"
    />
  </div>
</template>
