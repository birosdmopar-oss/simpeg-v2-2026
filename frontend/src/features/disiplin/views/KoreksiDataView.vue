<script setup lang="ts">
/**
 * Ajukan Koreksi Data — pegawai (PRD §6.2/§7.7, prototipe v31 `vKoreksiData()`): form (kasus berefektif milik sendiri, data yang
 * keliru 4 pilihan, tercatat, seharusnya, penjelasan ≤ 2000, bukti wajib) + permohonan sebelumnya dengan status
 * Diproses/Selesai/Ditolak dan tanggapan PIC (penolakan beralasan, keputusan 10 Sahisnu). Data `GET saya/koreksi-data`
 * (`kasus_tersedia`); kirim lewat ConfirmDialog → `POST saya/koreksi-data` (N03 ke PIC). Halaman berformulir: menggulir normal.
 */
import { computed, onMounted, reactive, ref } from 'vue'

import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBadge, UiButton, UiCard, UiContentSkeleton, UiFileField, UiNotice, UiSelect, UiTextarea, UiTextField, useToast } from '@/shared/ui'

import { EKSTENSI_BUKTI, LABEL_STATUS_KOREKSI, MAKS_PENJELASAN_KOREKSI, NADA_STATUS_KOREKSI, OPSI_DATA_KOREKSI } from '../constants'
import { formatWaktu, periksaKoreksiData } from '../kasus'
import { disiplinService, galatKolom, pesanGalat } from '../services/disiplin.service'
import type { HalamanKoreksiSaya, IsianKoreksiData } from '../types'

const toast = useToast()
const data = ref<HalamanKoreksiSaya | null>(null)
const memuat = ref(true)
const galatMuat = ref('')

const kosong = (): IsianKoreksiData => ({ id_kasus: null, data: '', tercatat: '', seharusnya: '', penjelasan: '', bukti: null })
const isian = reactive<IsianKoreksiData>(kosong())
const galat = ref<Record<string, string>>({})
const galatUmum = ref('')
const konfirmasi = ref(false)
const mengirim = ref(false)
const kunciBukti = ref(0)

const opsiKasus = computed(() =>
  (data.value?.kasus_tersedia ?? []).map((k) => ({ value: String(k.id), label: `${k.nomor} · ${k.hukuman ?? '—'}` })),
)

async function muat(): Promise<void> {
  try {
    data.value = await disiplinService.koreksiDataSaya(1, 50)
    if (isian.id_kasus === null && data.value.kasus_tersedia.length === 1) isian.id_kasus = data.value.kasus_tersedia[0]!.id
  } catch (err) {
    galatMuat.value = pesanGalat(err, 'Permohonan koreksi data gagal dimuat.')
  } finally {
    memuat.value = false
  }
}

function ajukan(): void {
  galatUmum.value = ''
  galat.value = periksaKoreksiData(isian)
  if (Object.keys(galat.value).length === 0) konfirmasi.value = true
}

async function kirim(): Promise<void> {
  mengirim.value = true
  try {
    const hasil = await disiplinService.ajukanKoreksiData(isian)
    konfirmasi.value = false
    toast.success(`Permohonan ${hasil.nomor} terkirim ke PIC Disiplin.`)
    Object.assign(isian, kosong())
    kunciBukti.value += 1
    await muat()
  } catch (err) {
    konfirmasi.value = false
    galat.value = galatKolom(err)
    galatUmum.value = pesanGalat(err, 'Permohonan gagal dikirim.')
  } finally {
    mengirim.value = false
  }
}

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="flex flex-col gap-4" data-testid="disiplin-koreksi-data">
      <div>
        <h1 class="text-xl font-semibold text-slate-900">Ajukan Koreksi Data</h1>
        <p class="text-sm text-v5-text-secondary">Untuk data disiplin, pemblokiran, atau potongan yang tidak sesuai keputusan.</p>
      </div>

      <UiContentSkeleton v-if="memuat" />
      <UiNotice v-else-if="galatMuat" tone="danger">{{ galatMuat }}</UiNotice>

      <div v-else-if="data" class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <UiCard v-if="data.kasus_tersedia.length === 0" data-testid="disiplin-koreksi-tidak-tersedia">
          <p class="text-sm text-slate-600">Koreksi data tersedia setelah ada keputusan yang efektif atas nama Anda.</p>
        </UiCard>
        <UiCard v-else>
          <form class="flex flex-col gap-4" novalidate data-testid="disiplin-koreksi-form" @submit.prevent="ajukan">
            <UiNotice v-if="galatUmum" tone="danger" data-testid="disiplin-koreksi-galat">{{ galatUmum }}</UiNotice>
            <UiSelect
              :model-value="isian.id_kasus === null ? '' : String(isian.id_kasus)"
              :options="opsiKasus"
              label="Kasus"
              placeholder="Pilih kasus"
              required
              :state="galat.id_kasus ? 'error' : 'default'"
              :help-text="galat.id_kasus"
              data-testid="disiplin-koreksi-kasus"
              @update:model-value="isian.id_kasus = $event === '' ? null : Number($event)"
            />
            <UiSelect
              v-model="isian.data"
              :options="OPSI_DATA_KOREKSI"
              label="Data yang keliru"
              placeholder="Pilih data"
              required
              :state="galat.data ? 'error' : 'default'"
              :help-text="galat.data"
              data-testid="disiplin-koreksi-jenis-data"
            />
            <div class="grid gap-4 sm:grid-cols-2">
              <UiTextField
                v-model="isian.tercatat"
                label="Data yang tercatat"
                :max-chars="500"
                required
                :state="galat.tercatat ? 'error' : 'default'"
                :help-text="galat.tercatat"
                data-testid="disiplin-koreksi-tercatat"
              />
              <UiTextField
                v-model="isian.seharusnya"
                label="Seharusnya"
                :max-chars="500"
                required
                :state="galat.seharusnya ? 'error' : 'default'"
                :help-text="galat.seharusnya"
                data-testid="disiplin-koreksi-seharusnya"
              />
            </div>
            <UiTextarea
              v-model="isian.penjelasan"
              label="Penjelasan"
              :max-chars="MAKS_PENJELASAN_KOREKSI"
              :rows="3"
              required
              :error="galat.penjelasan"
              testid="disiplin-koreksi-penjelasan"
            />
            <div>
              <UiFileField
                :key="kunciBukti"
                label="Bukti pendukung"
                :allowed="EKSTENSI_BUKTI"
                :max-mb="10"
                hint="Wajib · contoh: slip tunjangan · PDF, JPG, atau PNG · maks. 10 MB"
                appearance="dropzone"
                data-testid="disiplin-koreksi-bukti"
                @change="isian.bukti = $event"
              />
              <p v-if="galat.bukti" class="mt-1 text-sm text-red-700" role="alert" data-testid="disiplin-koreksi-galat-bukti">{{ galat.bukti }}</p>
            </div>
            <div class="flex justify-end">
              <UiButton type="submit" :disabled="mengirim" data-testid="disiplin-koreksi-kirim">Kirim permohonan</UiButton>
            </div>
          </form>
        </UiCard>

        <aside class="flex flex-col gap-4">
          <UiCard title="Permohonan sebelumnya" data-testid="disiplin-koreksi-sebelumnya">
            <p v-if="data.items.length === 0" class="text-sm text-slate-500">Belum ada permohonan.</p>
            <ul v-else class="divide-y divide-slate-100">
              <li v-for="r in data.items" :key="r.id" class="py-2 text-sm" :data-testid="`disiplin-koreksi-item-${r.id}`">
                <div class="flex items-start justify-between gap-2">
                  <div>
                    <p class="text-slate-900">{{ r.nomor }} · {{ r.data_label }}</p>
                    <p class="text-xs text-slate-500">
                      Diajukan {{ formatWaktu(r.diajukan_pada) }}{{ r.selesai_pada ? ` · diselesaikan ${formatWaktu(r.selesai_pada)}` : '' }}
                    </p>
                  </div>
                  <UiBadge :tone="NADA_STATUS_KOREKSI[r.status]">{{ LABEL_STATUS_KOREKSI[r.status] }}</UiBadge>
                </div>
                <p v-if="r.tanggapan" class="mt-1 text-xs text-slate-600">{{ r.status === 'ditolak' ? 'Alasan penolakan' : 'Tanggapan' }}: {{ r.tanggapan }}</p>
              </li>
            </ul>
          </UiCard>
          <UiNotice tone="info">Diproses PIC Disiplin dalam batas waktu layanan sejak permohonan lengkap; setiap perubahan tercatat di riwayat kasus.</UiNotice>
        </aside>
      </div>

      <ConfirmDialog
        v-model:open="konfirmasi"
        title="Kirim permohonan koreksi data?"
        description="Permohonan dan bukti dikirim ke PIC Disiplin. Status dan tanggapannya tampil di daftar permohonan."
        confirm-label="Ya, kirim"
        :loading="mengirim"
        keep-open
        @confirm="kirim"
      />
    </section>
  </RedesignShell>
</template>
