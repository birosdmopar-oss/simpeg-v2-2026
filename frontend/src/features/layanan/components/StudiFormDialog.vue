<script setup lang="ts">
/**
 * Form pengajuan / ubah Tugas Belajar dan Izin Belajar (`jenis` dari `studiConfig`). Slot berkas, label slot, dan
 * berkas wajib DARI SERVER (`opsi.slot_berkas`, `opsi.berkas_wajib`); jenjang dan up juga dari opsi. Role 2/6/7 untuk diri
 * sendiri; role 1/3 memilih pegawai (`PegawaiPicker`, lalu `opsi?nip=`). Kolom status dan SK hanya untuk role 1 (server
 * menegakkan aturan data SK saat status 1). Galat 422 per kolom ditampilkan di field masing-masing.
 *
 * CR-251 (V5 Fase 4, Figma F-05/F-06/G-02): kerangka `UiFormDialog` (xl), isian V5, berkas `UiFileField
 * appearance="dropzone"` dalam grid 2 kolom; Pilih Pegawai dan Status Awal di baris pertama (a9). Isian, validasi, tanda
 * wajib, dan teks tetap main.
 */
import { computed, reactive, ref, watch } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { describeApiError, pesanGalatPermintaan, splitValidationErrors } from '@/features/kepegawaian/services/apiErrors'
import { FORM_ALERT_CLASS, FORM_GRID_CLASS, FORM_WIDE_CLASS } from '@/shared/components/formLayout'
import { useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiFileField, UiFormDialog, UiNotice, UiSelect, UiTextField, UiContentSkeleton } from '@/shared/ui'
import type { SelectOption } from '@/shared/ui'

import PegawaiPicker from './PegawaiPicker.vue'
import type { StudiConfig } from '../studiConfig'
import { kolomSkStudi, type StudiIsian, type StudiItem, type StudiOpsi, type StudiService } from '../services/studi.service'

const props = defineProps<{ open: boolean; row: StudiItem | null; cfg: StudiConfig; service: StudiService }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const BERKAS = { allowed: ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'] } as const
const KOLOM_TETAP = ['id_jenjang_pendidikan', 'institusi_pendidikan', 'jurusan_pendidikan', 'lokasi_pendidikan', 'lembaga_yang_mendanai', 'up', 'tgl_mulai', 'tgl_akhir', 'dalam_negeri', 'tembusan', 'keterangan']

const auth = useAuthStore()
const admin = computed(() => auth.role === Role.SUPER_ADMIN)
/**
 * Role 1 dan 3 mengajukan untuk pegawai lain (kontrak `POST tb|ib`: role 3 `nip` dalam lingkup). CR-389: dulu pemilih
 * pegawai hanya tampil untuk role 1, sehingga Simpan Admin Satker ditolak tanpa pesan yang terlihat.
 */
const memilihPegawai = computed(() => admin.value || auth.role === Role.ADMIN_SATKER)
const edit = computed(() => props.row !== null)
const sk = computed(() => kolomSkStudi(props.cfg.jenis))

const opsi = ref<StudiOpsi | null>(null)
const memuat = ref(false)
const errors = ref<Record<string, string>>({})
const umum = ref('')
const busy = ref(false)
const berkas = reactive<Record<string, File | undefined>>({})
const kunciBerkas = ref(0)

const isian = reactive({
  nip: '',
  id_jenjang_pendidikan: '',
  institusi_pendidikan: '',
  jurusan_pendidikan: '',
  lokasi_pendidikan: '',
  lembaga_yang_mendanai: '',
  up: '',
  tgl_mulai: '',
  tgl_akhir: '',
  dalam_negeri: '1',
  tembusan: '',
  keterangan: '',
  status: '0',
  no_sk: '',
  tgl_sk: '',
  ds: '',
  no_ds: '',
  tgl_ds: '',
  perihal_ds: '',
})

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum,
  isian: () => {
    const { no_sk, tgl_sk, ds, no_ds, tgl_ds, perihal_ds, ...lain } = isian
    const k = sk.value
    return { ...lain, [k.no_sk]: no_sk, [k.tgl_sk]: tgl_sk, [k.ds]: ds, [k.no_ds]: no_ds, [k.tgl_ds]: tgl_ds, [k.perihal_ds]: perihal_ds, ...berkas }
  },
  ikut: { tgl_mulai: ['tgl_akhir'], tgl_akhir: ['tgl_mulai'] },
})

const JENIS_OPSI: SelectOption[] = [
  { value: '1', label: 'Dalam negeri' },
  { value: '2', label: 'Luar negeri' },
]
const STATUS_OPSI: SelectOption[] = [
  { value: '0', label: 'Pengajuan (menunggu verifikasi)' },
  { value: '1', label: 'Langsung disetujui' },
]
const jenjangOpsi = computed<SelectOption[]>(() => (opsi.value?.jenjang_pendidikan ?? []).map((j) => ({ value: String(j.id_jenjang_pendidikan), label: j.jenjang_pendidikan })))
const tampilSk = computed(() => admin.value && (!props.cfg.statusAdminDipilih || isian.status === '1'))
const tampilStatus = computed(() => admin.value && props.cfg.statusAdminDipilih)
/** CR-396 (U-60): data SK wajib saat Tugas Belajar langsung disetujui (`ValidasiStudi::sk`); Izin Belajar tidak mewajibkannya. */
const skWajib = computed(() => tampilStatus.value && isian.status === '1')

/** Nilai awal dari baris (ubah) atau kosong (tambah). */
function reset(): void {
  errors.value = {}
  umum.value = ''
  for (const k of Object.keys(berkas)) delete berkas[k]
  kunciBerkas.value++
  const r = props.row
  Object.assign(isian, {
    nip: r?.nip ?? '',
    id_jenjang_pendidikan: r?.id_jenjang_pendidikan ? String(r.id_jenjang_pendidikan) : '',
    institusi_pendidikan: r?.institusi_pendidikan ?? '',
    jurusan_pendidikan: r?.jurusan_pendidikan ?? '',
    lokasi_pendidikan: r?.lokasi_pendidikan ?? '',
    lembaga_yang_mendanai: r?.lembaga_yang_mendanai ?? '',
    up: r?.up ?? '',
    tgl_mulai: r?.tgl_mulai ?? '',
    tgl_akhir: r?.tgl_akhir ?? '',
    dalam_negeri: String(r?.dalam_negeri ?? 1),
    tembusan: r?.tembusan ?? '',
    keterangan: r?.keterangan ?? '',
    status: String(r?.status ?? 0),
    no_sk: r?.sk.no_sk ?? '',
    tgl_sk: r?.sk.tgl_sk ?? '',
    ds: r?.sk.ds ?? '',
    no_ds: r?.sk.no_ds ?? '',
    tgl_ds: r?.sk.tgl_ds ?? '',
    perihal_ds: r?.sk.perihal_ds ?? '',
  })
}

/** CR-396 (O-75): jawaban untuk pegawai atau dialog yang sudah berganti dibuang (pola form Cuti). */
let urutOpsi = 0

async function muatOpsi(nip?: string): Promise<void> {
  const saya = ++urutOpsi
  memuat.value = true
  umum.value = ''
  try {
    const o = await props.service.opsi(nip)
    if (saya !== urutOpsi) return
    opsi.value = o
    if (!edit.value && o.up) isian.up = o.up
  } catch (e) {
    if (saya !== urutOpsi) return
    opsi.value = null
    umum.value = pesanGalatPermintaan(e)
  } finally {
    if (saya === urutOpsi) memuat.value = false
  }
}

watch(
  () => props.open,
  async (open) => {
    urutOpsi++
    memuat.value = false
    if (!open) return
    reset()
    await muatOpsi(props.row && memilihPegawai.value ? props.row.nip : undefined)
  },
  { immediate: true },
)

async function onPilihPegawai(nip: string): Promise<void> {
  isian.nip = nip
  opsi.value = null
  urutOpsi++
  memuat.value = false
  if (nip !== '') await muatOpsi(nip)
}

/** Isian dikirim sesuai hak: status dan SK hanya role 1. */
function payload(): StudiIsian {
  const data: StudiIsian = {
    id_jenjang_pendidikan: isian.id_jenjang_pendidikan,
    institusi_pendidikan: isian.institusi_pendidikan,
    jurusan_pendidikan: isian.jurusan_pendidikan,
    lokasi_pendidikan: isian.lokasi_pendidikan,
    lembaga_yang_mendanai: isian.lembaga_yang_mendanai,
    up: isian.up,
    tgl_mulai: isian.tgl_mulai,
    tgl_akhir: isian.tgl_akhir,
    dalam_negeri: isian.dalam_negeri,
    tembusan: isian.tembusan,
    keterangan: isian.keterangan,
  }
  if (memilihPegawai.value && !edit.value) data.nip = isian.nip.trim()
  if (admin.value) {
    if (tampilStatus.value) data.status = isian.status
    if (tampilSk.value) {
      data[sk.value.no_sk] = isian.no_sk
      data[sk.value.tgl_sk] = isian.tgl_sk
      data[sk.value.ds] = isian.ds
      data[sk.value.no_ds] = isian.no_ds
      data[sk.value.tgl_ds] = isian.tgl_ds
      data[sk.value.perihal_ds] = isian.perihal_ds
    }
  }
  return data
}

/** Kolom yang isiannya sedang tampil; galat kolom lain naik ke pesan umum supaya tidak hilang (CR-389, U-24). */
function kolomTampil(): string[] {
  const pegawai = memilihPegawai.value && !edit.value ? ['nip'] : []
  if (!opsi.value || !(opsi.value.can_create || edit.value)) return pegawai
  return [...pegawai, ...KOLOM_TETAP, ...(tampilStatus.value ? ['status'] : []), ...(tampilSk.value ? Object.values(sk.value) : []), ...opsi.value.slot_berkas.map((s) => s.tag)]
}

async function simpan(): Promise<void> {
  busy.value = true
  errors.value = {}
  umum.value = ''
  try {
    if (props.row) await props.service.ubah(props.row.id, payload(), berkas)
    else await props.service.tambah(payload(), berkas)
    emit('saved')
    emit('update:open', false)
  } catch (e) {
    const v = splitValidationErrors(e, kolomTampil())
    errors.value = v.fields
    umum.value = v.general.length ? v.general.join(' ') : Object.keys(v.fields).length ? '' : describeApiError(e).message
  } finally {
    busy.value = false
  }
}

function tutup(): void {
  if (!busy.value) emit('update:open', false)
}

const state = (k: string): 'default' | 'error' => (errors.value[k] ? 'error' : 'default')
const pesan = (k: string): string | undefined => errors.value[k] || undefined
</script>

<template>
  <UiFormDialog
    :tahan="busy"
    :open="open"
    :title="`${edit ? 'Ubah' : 'Ajukan'} ${cfg.judul}`"
    description="Batas dan kelengkapan berkas diperiksa server saat disimpan."
    size="xl"
    :testid="`${cfg.testid}-form-dialog`"
    @update:open="(v) => (v ? emit('update:open', true) : tutup())"
  >
    <UiContentSkeleton v-if="memuat && !(memilihPegawai && !edit)" varian="form" class="py-6" :data-testid="`${cfg.testid}-form-memuat`" />

    <form v-else :id="`${cfg.testid}-form`" :class="FORM_GRID_CLASS" novalidate :data-testid="`${cfg.testid}-form`" @submit.prevent="simpan">
      <p v-if="umum" role="alert" :class="FORM_ALERT_CLASS" :data-testid="`${cfg.testid}-form-error`">{{ umum }}</p>

      <PegawaiPicker v-if="memilihPegawai && !edit" :class="tampilStatus && opsi && (opsi.can_create || edit) ? '' : FORM_WIDE_CLASS" :nip="isian.nip" :error="errors.nip" @pilih="onPilihPegawai" />
      <UiSelect v-if="tampilStatus && opsi && (opsi.can_create || edit)" v-model="isian.status" label="Status Awal" :options="STATUS_OPSI" :state="state('status')" :help-text="pesan('status')" />
      <UiNotice v-if="opsi && !opsi.can_create && !edit" appearance="v5" tone="warning" :class="FORM_WIDE_CLASS">Pengajuan {{ cfg.judul }} tidak dapat dibuat untuk pegawai ini.</UiNotice>

      <!-- CR-389 (U-49): pemilih pegawai tetap terpasang selama opsi dimuat, jadi nama yang dipilih tidak hilang. -->
      <UiContentSkeleton v-if="memuat" varian="form" :class="FORM_WIDE_CLASS" :data-testid="`${cfg.testid}-form-memuat`" />
      <template v-if="opsi && (opsi.can_create || edit)">
        <UiSelect
          v-model="isian.id_jenjang_pendidikan"
          label="Jenjang Pendidikan"
          :options="jenjangOpsi"
          searchable
          required
          :state="state('id_jenjang_pendidikan')"
          :help-text="pesan('id_jenjang_pendidikan')"
          :data-testid="`${cfg.testid}-jenjang`"
        />
        <UiSelect v-model="isian.dalam_negeri" label="Lokasi Studi" :options="JENIS_OPSI" :state="state('dalam_negeri')" :help-text="pesan('dalam_negeri')" />
        <UiTextField v-model="isian.institusi_pendidikan" appearance="v5" label="Institusi Pendidikan" required :state="state('institusi_pendidikan')" :help-text="pesan('institusi_pendidikan')" />
        <UiTextField v-model="isian.jurusan_pendidikan" appearance="v5" label="Jurusan" required :state="state('jurusan_pendidikan')" :help-text="pesan('jurusan_pendidikan')" />
        <UiTextField v-model="isian.lokasi_pendidikan" appearance="v5" label="Lokasi Pendidikan" required :state="state('lokasi_pendidikan')" :help-text="pesan('lokasi_pendidikan')" />
        <UiTextField v-model="isian.lembaga_yang_mendanai" appearance="v5" label="Lembaga yang Mendanai" required :state="state('lembaga_yang_mendanai')" :help-text="pesan('lembaga_yang_mendanai')" />
        <UiTextField v-model="isian.up" appearance="v5" label="Unit Pendidikan (UP)" required :state="state('up')" :help-text="pesan('up')" />
        <UiTextField v-model="isian.tgl_mulai" appearance="v5" type="date" label="Tanggal Mulai" required :state="state('tgl_mulai')" :help-text="pesan('tgl_mulai')" />
        <UiTextField v-model="isian.tgl_akhir" appearance="v5" type="date" label="Tanggal Akhir" required :state="state('tgl_akhir')" :help-text="pesan('tgl_akhir')" />
        <UiTextField v-model="isian.tembusan" appearance="v5" label="Tembusan" :state="state('tembusan')" :help-text="pesan('tembusan')" />
        <UiTextField v-model="isian.keterangan" appearance="v5" label="Keterangan" :state="state('keterangan')" :help-text="pesan('keterangan')" />

        <template v-if="tampilSk">
          <p :class="FORM_WIDE_CLASS" class="text-[0.875rem] font-semibold leading-[1.375rem] text-v5-text">Data SK</p>
          <UiTextField v-model="isian.no_sk" appearance="v5" label="No. SK" :required="skWajib" :state="state(sk.no_sk)" :help-text="pesan(sk.no_sk)" />
          <UiTextField v-model="isian.tgl_sk" appearance="v5" type="date" label="Tanggal SK" :required="skWajib" :state="state(sk.tgl_sk)" :help-text="pesan(sk.tgl_sk)" />
          <UiTextField v-model="isian.ds" appearance="v5" label="Dasar SK" :required="skWajib" :state="state(sk.ds)" :help-text="pesan(sk.ds)" />
          <UiTextField v-model="isian.no_ds" appearance="v5" label="No. Dasar" :required="skWajib" :state="state(sk.no_ds)" :help-text="pesan(sk.no_ds)" />
          <UiTextField v-model="isian.tgl_ds" appearance="v5" type="date" label="Tanggal Dasar" :state="state(sk.tgl_ds)" :help-text="pesan(sk.tgl_ds)" />
          <UiTextField v-model="isian.perihal_ds" appearance="v5" label="Perihal Dasar" :state="state(sk.perihal_ds)" :help-text="pesan(sk.perihal_ds)" />
        </template>

        <p :class="FORM_WIDE_CLASS" class="text-[0.875rem] font-semibold leading-[1.375rem] text-v5-text">Berkas</p>
        <div v-for="slot in opsi.slot_berkas" :key="`${slot.tag}-${kunciBerkas}`">
          <UiFileField
            appearance="dropzone"
            :label="opsi.berkas_wajib && !edit ? `${slot.label} *` : slot.label"
            :allowed="[...BERKAS.allowed]"
            :hint="edit ? 'Berkas yang sudah ada tetap dipakai bila tidak diganti.' : opsi.berkas_wajib ? 'Wajib diunggah.' : ''"
            :error="errors[slot.tag]"
            :data-testid="`${cfg.testid}-berkas-${slot.tag}`"
            @change="(f: File | null) => (berkas[slot.tag] = f ?? undefined)"
          />
        </div>
      </template>
    </form>

    <template #footer="{ tutup: mintaTutup }">
      <UiButton variant="secondary" appearance="soft" :disabled="busy" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" :form="`${cfg.testid}-form`" :disabled="busy || memuat || (opsi !== null && !opsi.can_create && !edit)" :data-testid="`${cfg.testid}-simpan`">
        {{ busy ? 'Menyimpan…' : 'Simpan' }}
      </UiButton>
    </template>
  </UiFormDialog>
</template>
