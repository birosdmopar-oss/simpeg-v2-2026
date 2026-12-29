<script setup lang="ts">
/**
 * Dialog tambah/ubah Penyesuaian Tukin per NIP (5B MAKE-045, PRD 5B §7.3.10; PRD 5C §7.4; role 1). Pola dialog 5A
 * (`PresensiManualDialog`). Validasi yang mengikat (NIP ada, bulan ≥ 2024-04, rentang, persen, alasan, tumpang tindih)
 * di server; galat 422 ditampilkan per field, 409 `konflik_data` sebagai pesan umum. NIP hanya terkunci saat ubah.
 * Status tidak ada di form (AGENTS §1: diubah lewat ⋮). CR-278: tampilan mengikuti Figma Fase 5 F-02 (kerangka dialog V5);
 * layar legacy untuk fitur ini tidak ada (data hard-code).
 */
import { computed, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import { UiButton, UiFormDialog, UiNotice, UiTextField } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { useGalatForm } from '@/shared/composables/useGalatForm'

import { labelBulan } from '../formatLaporan'
import { penyesuaianTukinService, type IsianPenyesuaian, type PenyesuaianTukin } from '../services/penyesuaianTukin.service'

const props = defineProps<{
  open: boolean
  /** null = tambah; baris = ubah. */
  baris: PenyesuaianTukin | null
}>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [pesan: string] }>()

const isEdit = computed(() => props.baris !== null)
const nip = ref('')
const bulanMulai = ref('')
const bulanAkhir = ref('')
const persen = ref('')
const alasan = ref('')
const errors = ref<Record<string, string>>({})
const formError = ref('')
const menyimpan = ref(false)

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum: formError,
  isian: () => ({ nip: nip.value, bulan_mulai: bulanMulai.value, bulan_akhir: bulanAkhir.value, persen: persen.value, alasan: alasan.value }),
  ikut: { bulan_mulai: ['bulan_akhir'], bulan_akhir: ['bulan_mulai'] },
})

watch(
  () => [props.open, props.baris] as const,
  ([open, b]) => {
    if (!open) return
    nip.value = b?.nip ?? ''
    bulanMulai.value = b?.bulan_mulai ?? ''
    bulanAkhir.value = b?.bulan_akhir ?? ''
    persen.value = b?.persen ?? ''
    alasan.value = b?.alasan ?? ''
    errors.value = {}
    formError.value = ''
  },
  { immediate: true },
)

/** Koma desimal Indonesia diterima di isian; server menerima titik. */
const persenServer = (nilai: string): string => nilai.trim().replace(',', '.')

function isian(): IsianPenyesuaian {
  return {
    nip: nip.value.trim(),
    bulan_mulai: bulanMulai.value,
    bulan_akhir: bulanAkhir.value,
    persen: persenServer(persen.value),
    alasan: alasan.value.trim(),
  }
}

async function simpan(event: Event): Promise<void> {
  event.preventDefault()
  if (menyimpan.value) return
  menyimpan.value = true
  errors.value = {}
  formError.value = ''
  try {
    if (props.baris) {
      await penyesuaianTukinService.ubah(props.baris.id, isian())
      emit('saved', `Penyesuaian Tukin ${props.baris.nama || props.baris.nip} (${labelBulan(bulanMulai.value)} s.d. ${labelBulan(bulanAkhir.value)}) diperbarui.`)
    } else {
      const baru = await penyesuaianTukinService.tambah(isian())
      emit('saved', `Penyesuaian Tukin ${baru.nama || baru.nip} (${labelBulan(baru.bulan_mulai)} s.d. ${labelBulan(baru.bulan_akhir)}) ditambahkan.`)
    }
    emit('update:open', false)
  } catch (err) {
    if (isApiError(err) && err.status === 422 && err.errors) {
      errors.value = Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, String(v[0] ?? '')]))
      formError.value = 'Periksa kembali isian yang ditandai.'
    } else {
      formError.value = isApiError(err) && (err.status === 403 || err.status === 404 || err.status === 409) && err.message ? err.message : describeApiError(err).message
    }
  } finally {
    menyimpan.value = false
  }
}
/** CR-212 R2: batas keras alasan (sama dengan teks bantu "Maks. 255 karakter" dan BE). */
const ALASAN_PENYESUAIAN_MAKS = 255
</script>

<template>
  <!-- CR-278: kerangka dialog V5 (Figma Fase 5 F-02): isian label-kiri satu per baris, Batal Secondary V5 + Simpan navy. -->
  <UiFormDialog
    :tahan="menyimpan"
    :open="open"
    :title="isEdit ? 'Edit Penyesuaian Tukin' : 'Tambah Penyesuaian Tukin'"
    description="Persen negatif = pengurangan (mis. -20). Rentang bulan dibatasi mulai April 2024. Tidak boleh tumpang tindih dengan penyesuaian aktif NIP yang sama. Status diubah lewat menu ⋮."
    size="sm"
    testid="penyesuaian-tukin-dialog"
    @update:open="(v) => !menyimpan && emit('update:open', v)"
  >
    <form id="penyesuaian-tukin-form" class="space-y-3" novalidate data-testid="penyesuaian-tukin-form" @submit="simpan">
      <UiNotice v-if="formError" appearance="v5" tone="danger" data-testid="penyesuaian-tukin-error">{{ formError }}</UiNotice>
      <UiTextField
        v-model="nip"
        name="nip"
        label="NIP"
        inputmode="numeric"
        required
        layout="inline"
        :disabled="isEdit || menyimpan"
        :state="errors.nip ? 'error' : 'default'"
        :help-text="errors.nip ?? (isEdit ? 'NIP tidak dapat diubah.' : '')"
        data-testid="penyesuaian-tukin-nip"
      />
      <UiTextField
        v-model="bulanMulai"
        name="bulan_mulai"
        type="month"
        label="Bulan Mulai"
        required
        layout="inline"
        :disabled="menyimpan"
        :state="errors.bulan_mulai ? 'error' : 'default'"
        :help-text="errors.bulan_mulai ?? ''"
        data-testid="penyesuaian-tukin-bulan-mulai"
      />
      <UiTextField
        v-model="bulanAkhir"
        name="bulan_akhir"
        type="month"
        label="Bulan Akhir"
        required
        layout="inline"
        :disabled="menyimpan"
        :state="errors.bulan_akhir ? 'error' : 'default'"
        :help-text="errors.bulan_akhir ?? ''"
        data-testid="penyesuaian-tukin-bulan-akhir"
      />
      <UiTextField
        v-model="persen"
        name="persen"
        inputmode="decimal"
        label="Persen Penyesuaian (%)"
        placeholder="-20"
        required
        layout="inline"
        :disabled="menyimpan"
        :state="errors.persen ? 'error' : 'default'"
        :help-text="errors.persen ?? 'Maks. dua angka di belakang koma; antara -100 dan 100, tidak boleh 0.'"
        data-testid="penyesuaian-tukin-persen"
      />
      <UiTextField
        v-model="alasan"
        name="alasan"
        label="Alasan"
        required
        layout="inline"
        :max-chars="ALASAN_PENYESUAIAN_MAKS"
        :disabled="menyimpan"
        :state="errors.alasan ? 'error' : 'default'"
        :help-text="errors.alasan ?? 'Maks. 255 karakter, mis. Predikat Kinerja Sangat Kurang.'"
        data-testid="penyesuaian-tukin-alasan"
      />
    </form>
    <template #footer="{ tutup: mintaTutup }">
      <UiButton type="button" variant="secondary" appearance="v5" :disabled="menyimpan" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" form="penyesuaian-tukin-form" appearance="v5" :loading="menyimpan" data-testid="penyesuaian-tukin-simpan">Simpan</UiButton>
    </template>
  </UiFormDialog>
</template>
