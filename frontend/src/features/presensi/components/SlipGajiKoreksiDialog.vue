<script setup lang="ts">
/**
 * Koreksi 28 komponen slip (`PUT slip-gaji/{id}`, PRD 5A §7.3.4) [K `admin_list.php:208-268` "Koreksi Data Komponen
 * Gaji"]: GPP kiri, TK kanan (satu kolom ≤ 600 px). Nilai = desimal titik kanonik server (mis. "4500000.00"); validasi
 * yang mengikat (wajib, non-negatif, format) di server dan galat 422 ditampilkan per kolom. Status dibuka, token QR, dan
 * uang makan tidak bisa dikoreksi [K `Lsl_gaji.php:810`].
 */
import { X } from 'lucide-vue-next'
import { DialogClose, DialogDescription, DialogOverlay, DialogPortal, DialogTitle } from 'radix-vue'
import { computed, ref, watch } from 'vue'

import { isApiError } from '@/lib/axios'
import { UiButton, UiNotice, UiTextField } from '@/shared/ui'

import { describeApiError } from '@/features/kepegawaian/services/apiErrors'
import { useGalatForm } from '@/shared/composables/useGalatForm'

import { formatRupiah } from '../services/slipGaji.service'
import { labelPeriode, slipGajiAdminService } from '../services/slipGajiAdmin.service'
import { KELOMPOK_GPP, KOLOM_GPP, KOLOM_TK, LABEL_KOLOM, type SlipAdmin } from '../types'
import UiDialogContent from '@/shared/ui/UiDialogContent.vue'
import UiDialogRoot from '@/shared/ui/UiDialogRoot.vue'

const props = defineProps<{ open: boolean; slip: SlipAdmin | null }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [slip: SlipAdmin] }>()

const nilai = ref<Record<string, string>>({})
const errors = ref<Record<string, string>>({})
const formError = ref('')
const menyimpan = ref(false)

/** CR-389: gulir/fokus ke isian galat pertama setelah ditolak; galat hilang saat isiannya diubah. */
useGalatForm({
  galat: errors,
  umum: formError,
  isian: () => ({ ...nilai.value }),
})

watch(
  () => [props.open, props.slip] as const,
  ([open, slip]) => {
    if (open && slip) {
      nilai.value = Object.fromEntries([...KOLOM_GPP, ...KOLOM_TK].map((k) => [k, slip.rincian[k] ?? '0.00']))
      errors.value = {}
      formError.value = ''
    }
  },
  { immediate: true },
)

/**
 * CR-356 (K-15, putusan Horii 22-12): Gaji Bersih tetap nilai berkas (tidak dihitung ulang), tetapi admin diperingatkan bila
 * tidak sama dengan penghasilan dikurangi potongan. Hanya peringatan; Simpan tidak dikunci. null = cocok / isian belum sah.
 */
const selisihBersih = computed(() => {
  const sen = (k: string): number => (/^\d+(\.\d{1,2})?$/.test((nilai.value[k] ?? '').trim()) ? Math.round(Number(nilai.value[k]) * 100) : Number.NaN)
  const jumlah = (kelompok: { kolom: string[] }[]): number => kelompok.flatMap((k) => k.kolom).reduce((n, k) => n + sen(k), 0)
  const hitung = jumlah(KELOMPOK_GPP.penghasilan) - jumlah(KELOMPOK_GPP.potongan)
  const bersih = sen('bersih_gpp')
  if (Number.isNaN(hitung) || Number.isNaN(bersih) || Math.abs(hitung - bersih) < 100) return null // CR-377: selisih di bawah satu rupiah tidak terlihat di angka yang tampil
  return { hitung: formatRupiah((hitung / 100).toFixed(2)), bersih: formatRupiah((bersih / 100).toFixed(2)) }
})

async function simpan(event: Event): Promise<void> {
  event.preventDefault()
  if (!props.slip || menyimpan.value) return
  menyimpan.value = true
  errors.value = {}
  formError.value = ''
  try {
    const hasil = await slipGajiAdminService.koreksi(props.slip.id, { ...nilai.value })
    emit('saved', hasil)
    emit('update:open', false)
  } catch (err) {
    if (isApiError(err) && err.status === 422 && err.errors) {
      errors.value = Object.fromEntries(Object.entries(err.errors).map(([k, v]) => [k, Array.isArray(v) ? String(v[0] ?? '') : String(v)]))
      formError.value = 'Periksa kembali isian yang ditandai.'
    } else {
      formError.value = describeApiError(err).message
    }
  } finally {
    menyimpan.value = false
  }
}
</script>

<template>
  <UiDialogRoot v-slot="{ tutup: mintaTutup }" :tahan="menyimpan" :open="open" @update:open="(v) => !menyimpan && emit('update:open', v)">
    <DialogPortal>
      <!-- CR-275: kulit modal V5 (backdrop terang ber-blur, radius dan bayangan V5); struktur dan isi tidak berubah. -->
      <DialogOverlay class="fixed inset-0 z-40 bg-slate-900/20 backdrop-blur-[6px]" />
      <UiDialogContent
        class="scrollbar-slim fixed left-1/2 top-1/2 z-50 max-h-[calc(100vh-2rem)] w-[calc(100%-2rem)] max-w-3xl -translate-x-1/2 -translate-y-1/2 overflow-y-auto rounded-v5-xl border border-white/75 bg-white p-6 shadow-v5-glass-thick focus:outline-none"
        data-testid="slip-koreksi-dialog"
      >
        <div class="mb-4 flex items-start justify-between gap-3">
          <div>
            <DialogTitle class="text-[1.375rem] font-semibold leading-[1.875rem] tracking-[-0.3px] text-v5-text">Koreksi Data Komponen Gaji</DialogTitle>
            <DialogDescription class="mt-1 text-[0.8125rem] leading-5 text-v5-text-muted">
              {{ slip?.pegawai.nama ?? '-' }} · NIP {{ slip?.nip }} · {{ slip ? slip.label || labelPeriode(slip.periode) : '' }}
            </DialogDescription>
          </div>
          <DialogClose :disabled="menyimpan" class="-mr-1 grid h-9 w-9 shrink-0 place-items-center rounded-full text-v5-text-muted transition hover:bg-slate-100 hover:text-v5-text disabled:opacity-50" aria-label="Tutup">
            <X class="h-5 w-5" aria-hidden="true" />
          </DialogClose>
        </div>

        <form novalidate data-testid="slip-koreksi-form" @submit="simpan">
          <UiNotice v-if="formError" appearance="v5" tone="danger" class="mb-4" data-testid="slip-koreksi-error">{{ formError }}</UiNotice>

          <div class="grid grid-cols-1 gap-6 min-[601px]:grid-cols-2">
            <fieldset>
              <legend class="mb-2 w-full border-b border-slate-200 pb-1 text-caption font-semibold uppercase tracking-wide text-brand-primary">GPP (Rupiah)</legend>
              <div class="space-y-2">
                <UiTextField
                  v-for="k in KOLOM_GPP"
                  :key="k"
                  v-model="nilai[k]"
                  :name="k"
                  :label="LABEL_KOLOM[k]"
                  inputmode="decimal"
                  required
                  :state="errors[k] ? 'error' : 'default'"
                  :help-text="errors[k] ?? ''"
                  :disabled="menyimpan"
                  :data-testid="`slip-koreksi-${k}`"
                />
              </div>
            </fieldset>
            <fieldset>
              <legend class="mb-2 w-full border-b border-slate-200 pb-1 text-caption font-semibold uppercase tracking-wide text-success-strong">TK (Rupiah)</legend>
              <div class="space-y-2">
                <UiTextField
                  v-for="k in KOLOM_TK"
                  :key="k"
                  v-model="nilai[k]"
                  :name="k"
                  :label="LABEL_KOLOM[k]"
                  inputmode="decimal"
                  required
                  :state="errors[k] ? 'error' : 'default'"
                  :help-text="errors[k] ?? ''"
                  :disabled="menyimpan"
                  :data-testid="`slip-koreksi-${k}`"
                />
              </div>
              <UiNotice appearance="v5" tone="info" class="mt-4">
                Uang makan dihitung otomatis dari presensi SIMPEG (bulan sebelumnya) saat slip dibuka dan tidak dapat dikoreksi di sini.
                Format nilai: angka dengan titik desimal, mis. 4500000.00.
              </UiNotice>
            </fieldset>
          </div>

          <UiNotice v-if="selisihBersih" appearance="v5" tone="warning" title="Gaji Bersih tidak cocok" class="mt-6" data-testid="slip-koreksi-selisih">
            Penghasilan dikurangi potongan = Rp. {{ selisihBersih.hitung }}, sedangkan Gaji Bersih (GPP) tertulis Rp. {{ selisihBersih.bersih }}. Periksa
            lagi sebelum menyimpan.
          </UiNotice>

          <div class="mt-6 flex flex-wrap justify-end gap-2">
            <UiButton variant="secondary" appearance="v5" :disabled="menyimpan" @click="mintaTutup">Batal</UiButton>
            <UiButton type="submit" :loading="menyimpan" data-testid="slip-koreksi-simpan">Simpan Perubahan</UiButton>
          </div>
        </form>
      </UiDialogContent>
    </DialogPortal>
  </UiDialogRoot>
</template>
