<script setup lang="ts">
/**
 * Presensi manual akun khusus (D-03, PRD 5A §7.6) [K `views/hr/employee/presensi/form.php`]: Tambah (NIP, tanggal, jam
 * masuk, jam pulang) atau Edit (NIP & tanggal tetap, hanya jam). Validasi yang mengikat (wajib, format, minimal satu jam,
 * urutan jam, tanggal ≤ hari ini, duplikat) di server; galat 422 ditampilkan per kolom. Jendela waktu & geofence tidak
 * berlaku untuk manual [K].
 */
import { computed, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import { UiButton, UiFormDialog, UiNotice, UiTextField } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { useGalatForm } from '@/shared/composables/useGalatForm'

import { formatJam, formatTanggal, presensiService } from '../services/presensi.service'
import type { BarisPresensiAdmin } from '../types'

const props = defineProps<{
  open: boolean
  /** null = tambah; baris = edit. */
  baris: BarisPresensiAdmin | null
  /** NIP bawaan saat tambah dari detail pegawai (masih bisa diubah). */
  nipAwal?: string
  namaPegawai?: string
}>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [pesan: string] }>()

const isEdit = computed(() => props.baris !== null)
const nip = ref('')
const tgl = ref('')
const jamMasuk = ref('')
const jamPulang = ref('')
const errors = ref<Record<string, string>>({})
const formError = ref('')
const menyimpan = ref(false)

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum: formError,
  isian: () => ({ nip: nip.value, tgl: tgl.value, jam_masuk: jamMasuk.value, jam_pulang: jamPulang.value }),
  ikut: { nip: ['tgl'], jam_masuk: ['jam_pulang'], jam_pulang: ['jam_masuk'] },
})

watch(
  () => [props.open, props.baris] as const,
  ([open, b]) => {
    if (!open) return
    nip.value = b?.nip ?? props.nipAwal ?? ''
    tgl.value = b?.tgl ?? ''
    jamMasuk.value = b?.jam_masuk ? formatJam(b.jam_masuk) : ''
    jamPulang.value = b?.jam_pulang ? formatJam(b.jam_pulang) : ''
    errors.value = {}
    formError.value = ''
  },
  { immediate: true },
)

async function simpan(event: Event): Promise<void> {
  event.preventDefault()
  if (menyimpan.value) return
  menyimpan.value = true
  errors.value = {}
  formError.value = ''
  try {
    if (props.baris) {
      // Pemilih jam bertingkat menit: jam yang tidak diubah dikirim apa adanya (termasuk detik), supaya server tidak
      // menganggapnya berubah dan tidak mengosongkan bukti lokasi jam itu (◻ Q5A-16).
      const asli = (baru: string, lama: string | null) => (lama && baru === formatJam(lama) ? lama : baru)
      await presensiService.ubahManual(props.baris.nip, props.baris.tgl, {
        jam_masuk: asli(jamMasuk.value, props.baris.jam_masuk),
        jam_pulang: asli(jamPulang.value, props.baris.jam_pulang),
      })
      emit('saved', `Presensi NIP ${props.baris.nip} tanggal ${formatTanggal(props.baris.tgl).tanggal} diperbarui.`)
    } else {
      await presensiService.tambahManual({ nip: nip.value, tgl: tgl.value, jam_masuk: jamMasuk.value, jam_pulang: jamPulang.value })
      emit('saved', `Presensi NIP ${nip.value.trim()} tanggal ${formatTanggal(tgl.value).tanggal} ditambahkan.`)
    }
    emit('update:open', false)
  } catch (err) {
    if (isApiError(err) && err.status === 422 && err.errors) {
      errors.value = Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, String(v[0] ?? '')]))
      formError.value = 'Periksa kembali isian yang ditandai.'
    } else {
      formError.value = isApiError(err) && (err.status === 403 || err.status === 404) && err.message ? err.message : describeApiError(err).message
    }
  } finally {
    menyimpan.value = false
  }
}
</script>

<template>
  <!-- CR-273: kerangka dialog V5 (Figma Fase 5 A-02 "Dialog Tambah/Edit Presensi"): isian label-kiri, Batal abu + Simpan navy. -->
  <UiFormDialog
    :tahan="menyimpan"
    :open="open"
    :title="isEdit ? 'Edit Presensi' : 'Tambah Presensi'"
    :description="isEdit ? 'NIP dan tanggal tidak dapat diubah.' : 'Presensi manual tidak dibatasi jendela waktu maupun lokasi.'"
    size="sm"
    testid="presensi-manual-dialog"
    @update:open="(v) => !menyimpan && emit('update:open', v)"
  >
    <form id="presensi-manual-form" class="space-y-3" novalidate data-testid="presensi-manual-form" @submit="simpan">
      <UiNotice v-if="formError" tone="danger" data-testid="presensi-manual-error">{{ formError }}</UiNotice>
      <p v-if="namaPegawai" class="text-[0.875rem] leading-5 text-v5-text">Pegawai: <strong class="font-medium">{{ namaPegawai }}</strong></p>
      <UiTextField
        v-model="nip"
        name="nip"
        label="NIP"
        layout="inline"
        inputmode="numeric"
        required
        :disabled="isEdit || menyimpan"
        :state="errors.nip ? 'error' : 'default'"
        :help-text="errors.nip ?? ''"
        data-testid="presensi-manual-nip"
      />
      <UiTextField
        v-model="tgl"
        name="tgl"
        type="date"
        label="Tanggal"
        layout="inline"
        required
        :disabled="isEdit || menyimpan"
        :state="errors.tgl ? 'error' : 'default'"
        :help-text="errors.tgl ?? ''"
        data-testid="presensi-manual-tgl"
      />
      <UiTextField
        v-model="jamMasuk"
        name="jam_masuk"
        type="time"
        label="Jam Masuk"
        layout="inline"
        :disabled="menyimpan"
        :state="errors.jam_masuk ? 'error' : 'default'"
        :help-text="errors.jam_masuk ?? ''"
        data-testid="presensi-manual-jam-masuk"
      />
      <UiTextField
        v-model="jamPulang"
        name="jam_pulang"
        type="time"
        label="Jam Pulang"
        layout="inline"
        :disabled="menyimpan"
        :state="errors.jam_pulang ? 'error' : 'default'"
        :help-text="errors.jam_pulang ?? ''"
        data-testid="presensi-manual-jam-pulang"
      />
      <p class="text-[0.75rem] leading-4 text-v5-text-muted">Isi minimal salah satu jam. Kosongkan untuk menghapus jam tersebut.</p>
    </form>
    <template #footer="{ tutup: mintaTutup }">
      <UiButton type="button" variant="secondary" appearance="v5" :disabled="menyimpan" @click="mintaTutup">Batal</UiButton>
      <UiButton type="submit" form="presensi-manual-form" :loading="menyimpan" data-testid="presensi-manual-simpan">Simpan</UiButton>
    </template>
  </UiFormDialog>
</template>
