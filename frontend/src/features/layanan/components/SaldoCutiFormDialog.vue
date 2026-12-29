<script setup lang="ts">
/**
 * Form saldo cuti (Modul C, role 1, 3): tambah (target 1 = semua pegawai aktif jenis 1/6 dalam lingkup, target 2 = satu
 * pegawai lewat `PegawaiPicker`) atau ubah kolom saldo satu baris. Batas per kolom dan aturan lewatan dari server (422
 * per kolom; target 2 yang sudah punya baris → 422 `errors.nip`). Respons tambah (`ringkasan`, `dilewati`) diteruskan
 * ke halaman apa adanya, tidak diringkas diam-diam.
 *
 * CR-249 (V5 Fase 4, Figma D-08 `2713:15377`): kerangka `UiFormDialog size="lg"`, isian V5 dua kolom, footer Batal +
 * Simpan. Isian, urutan, validasi, dan teks tidak berubah; teks bantu batas hanya dari galat server (tidak di-hardcode).
 *
 * CR-354 (UAT T-03): kolom wajib yang kosong ditolak di form (dulu `Number('')` = 0 sehingga tersimpan sebagai saldo 0), dan
 * tambah untuk semua pegawai meminta konfirmasi yang menyebut tahun dan angkanya.
 */
import { computed, reactive, ref, watch } from 'vue'

import { describeApiError, splitValidationErrors } from '@/features/kepegawaian/services/apiErrors'
import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { FORM_GRID_CLASS, FORM_WIDE_CLASS } from '@/shared/components/formLayout'
import { useGalatForm } from '@/shared/composables/useGalatForm'
import { UiButton, UiFormDialog, UiNotice, UiSelect, UiTextField } from '@/shared/ui'

import { cutiSaldoService, type HasilTambahSaldo, type SaldoCuti, type SaldoIsian } from '../services/cutiSaldo.service'

import PegawaiPicker from './PegawaiPicker.vue'

const props = defineProps<{ open: boolean; row: SaldoCuti | null; tahunAwal: number }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [hasil: HasilTambahSaldo | null]; basi: [] }>()

const KOLOM = ['target', 'nip', 'tahun', 'sisa_cuti', 'sisa_cuti_n1', 'sisa_cuti_n2', 'utang_cuti', 'sisa_cuti_ditangguhkan']
const TARGET_OPSI = [
  { value: '1', label: 'Semua pegawai aktif (PNS dan PPPK) dalam lingkup' },
  { value: '2', label: 'Satu pegawai' },
]

const edit = computed(() => props.row !== null)
const isian = reactive({ target: '1', nip: '', tahun: '', sisa_cuti: '', sisa_cuti_n1: '', sisa_cuti_n2: '', utang_cuti: '', sisa_cuti_ditangguhkan: '' })
const errors = ref<Record<string, string>>({})
const umum = ref('')
const busy = ref(false)

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({ galat: errors, umum, isian: () => ({ ...isian }), ikut: { target: ['nip'], tahun: ['nip'] } })
const konfirmasi = ref(false)

const WAJIB = ['sisa_cuti', 'sisa_cuti_n1', 'sisa_cuti_n2', 'utang_cuti'] as const

const angka = (v: string): number => Number(v.trim())

function reset(): void {
  errors.value = {}
  umum.value = ''
  konfirmasi.value = false
  Object.assign(isian, { target: '1', nip: '', tahun: String(props.tahunAwal), sisa_cuti: '', sisa_cuti_n1: '', sisa_cuti_n2: '', utang_cuti: '', sisa_cuti_ditangguhkan: '' })
  if (props.row) {
    Object.assign(isian, {
      nip: props.row.nip,
      tahun: String(props.row.tahun),
      sisa_cuti: String(props.row.sisa_cuti),
      sisa_cuti_n1: String(props.row.sisa_cuti_n1),
      sisa_cuti_n2: String(props.row.sisa_cuti_n2),
      utang_cuti: String(props.row.utang_cuti),
      sisa_cuti_ditangguhkan: String(props.row.sisa_cuti_ditangguhkan),
    })
  }
}

watch(
  () => props.open,
  (open) => {
    if (open) reset()
  },
  { immediate: true },
)

function onPilihPegawai(nip: string): void {
  isian.nip = nip
}

function isianSaldo(): SaldoIsian {
  const out: SaldoIsian = {
    sisa_cuti: angka(isian.sisa_cuti),
    sisa_cuti_n1: angka(isian.sisa_cuti_n1),
    sisa_cuti_n2: angka(isian.sisa_cuti_n2),
    utang_cuti: angka(isian.utang_cuti),
  }
  if (isian.sisa_cuti_ditangguhkan.trim() !== '') out.sisa_cuti_ditangguhkan = angka(isian.sisa_cuti_ditangguhkan)
  return out
}

const ringkasan = computed(
  () =>
    `Saldo tahun ${isian.tahun} untuk semua pegawai aktif dalam lingkup: Sisa Cuti (N) ${isian.sisa_cuti}, (N-1) ${isian.sisa_cuti_n1}, (N-2) ${isian.sisa_cuti_n2}, Utang Cuti ${isian.utang_cuti}` +
    `${isian.sisa_cuti_ditangguhkan.trim() === '' ? '' : `, Cuti Ditangguhkan ${isian.sisa_cuti_ditangguhkan}`}. Pegawai yang sudah punya saldo tahun itu dilewati.`,
)

/** Simpan dari form: kolom kosong ditolak lebih dulu; target semua pegawai menunggu konfirmasi. */
function ajukan(): void {
  if (busy.value) return
  umum.value = ''
  const wajib = edit.value ? WAJIB : (['tahun', ...WAJIB] as const)
  errors.value = Object.fromEntries(wajib.filter((k) => isian[k].trim() === '').map((k) => [k, 'Wajib diisi.']))
  // CR-396 (U-60): pegawai yang belum dipilih ditandai bersama kolom lain, tidak menunggu semua angka terisi.
  if (!edit.value && isian.target === '2' && isian.nip.trim() === '') errors.value.nip = 'Silakan pilih pegawai.'
  if (Object.keys(errors.value).length) return
  if (!edit.value && isian.target === '1') konfirmasi.value = true
  else void simpan()
}

async function simpan(): Promise<void> {
  busy.value = true
  errors.value = {}
  umum.value = ''
  try {
    if (props.row) {
      const { sisa_cuti, sisa_cuti_n1, sisa_cuti_n2, utang_cuti, sisa_cuti_ditangguhkan } = props.row
      await cutiSaldoService.ubah(props.row.id, { ...isianSaldo(), awal: { sisa_cuti, sisa_cuti_n1, sisa_cuti_n2, utang_cuti, sisa_cuti_ditangguhkan } })
      emit('saved', null)
    } else {
      const hasil = await cutiSaldoService.tambah({ target: isian.target === '2' ? 2 : 1, ...(isian.target === '2' ? { nip: isian.nip.trim() } : {}), tahun: angka(isian.tahun), ...isianSaldo() })
      emit('saved', hasil)
    }
    emit('update:open', false)
  } catch (e) {
    if (isApiError(e) && e.status === 409) {
      umum.value = e.message
      emit('basi')
      return
    }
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

const state = (k: string): 'default' | 'error' => (errors.value[k] ? 'error' : 'default')
const pesan = (k: string): string | undefined => errors.value[k] || undefined
</script>

<template>
  <UiFormDialog
    :tahan="busy"
    :open="open"
    :title="`${edit ? 'Ubah' : 'Tambah'} Saldo Cuti`"
    description="Batas tiap kolom dicek oleh sistem saat disimpan. Target semua pegawai melewati pegawai yang sudah punya saldo tahun itu."
    size="lg"
    testid="saldo-form-dialog"
    @update:open="(v) => (v ? emit('update:open', true) : tutup())"
  >
    <form id="saldo-form" :class="FORM_GRID_CLASS" novalidate data-testid="saldo-form" @submit.prevent="ajukan">
      <UiNotice v-if="umum" appearance="v5" tone="danger" :class="FORM_WIDE_CLASS" role="alert" data-testid="saldo-form-error">{{ umum }}</UiNotice>

      <template v-if="!edit">
        <UiSelect v-model="isian.target" label="Target" :options="TARGET_OPSI" :state="state('target')" :help-text="pesan('target')" data-testid="saldo-target" />
        <PegawaiPicker v-if="isian.target === '2'" :nip="isian.nip" :error="errors.nip" @pilih="onPilihPegawai" />
      </template>
      <UiTextField
        v-if="!edit"
        v-model="isian.tahun"
        type="number" appearance="v5"
        label="Tahun"
        required
        :state="state('tahun')"
        :help-text="pesan('tahun')"
        data-testid="saldo-tahun"
      />
      <p v-else :class="FORM_WIDE_CLASS" class="text-[0.875rem] leading-5 text-v5-text-secondary" data-testid="saldo-pegawai">{{ props.row?.nama }} ({{ props.row?.nip }}), tahun {{ props.row?.tahun }}</p>

      <UiTextField v-model="isian.sisa_cuti" type="number" appearance="v5" label="Sisa Cuti (N)" required :state="state('sisa_cuti')" :help-text="pesan('sisa_cuti')" data-testid="saldo-sisa" />
      <UiTextField v-model="isian.sisa_cuti_n1" type="number" appearance="v5" label="Sisa Cuti (N-1)" required :state="state('sisa_cuti_n1')" :help-text="pesan('sisa_cuti_n1')" data-testid="saldo-n1" />
      <UiTextField v-model="isian.sisa_cuti_n2" type="number" appearance="v5" label="Sisa Cuti (N-2)" required :state="state('sisa_cuti_n2')" :help-text="pesan('sisa_cuti_n2')" data-testid="saldo-n2" />
      <UiTextField v-model="isian.utang_cuti" type="number" appearance="v5" label="Utang Cuti" required :state="state('utang_cuti')" :help-text="pesan('utang_cuti')" data-testid="saldo-utang" />
      <UiTextField
        v-model="isian.sisa_cuti_ditangguhkan"
        type="number" appearance="v5"
        label="Cuti Ditangguhkan"
        :state="state('sisa_cuti_ditangguhkan')"
        :help-text="pesan('sisa_cuti_ditangguhkan')"
        data-testid="saldo-ditangguhkan"
      />

      <UiNotice v-if="!edit" appearance="v5" tone="info" :class="FORM_WIDE_CLASS" data-testid="saldo-info-target">
        Untuk target semua pegawai, baris yang sudah ada untuk tahun ini dilewati dan ditampilkan setelah simpan.
      </UiNotice>
    </form>
    <template #footer="{ tutup: mintaTutup }">
      <UiButton type="button" variant="secondary" appearance="soft" :disabled="busy" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" form="saldo-form" :loading="busy" data-testid="saldo-simpan">Simpan</UiButton>
    </template>
  </UiFormDialog>

  <ConfirmDialog
    :open="konfirmasi"
    title="Tambah saldo untuk semua pegawai?"
    :description="ringkasan"
    confirm-label="Ya, simpan"
    tone="warning"
    @update:open="(v) => (konfirmasi = v)"
    @confirm="simpan"
  />
</template>
