<script setup lang="ts">
/**
 * Catat Pengajuan keberatan/banding oleh terlapor (PRD §6.2/§7.8, prototipe v31 `vKeberatan()`; K-7 = A): tanggal pengajuan,
 * salinan surat (D6.2, PDF), tanda terima (D6.5, PDF/JPG/PNG; DBV-507), ringkasan alasan (opsional), pernyataan. AC-D08.2: dua
 * berkas + pernyataan wajib (klien; server tetap mengikat). Kirim lewat ConfirmDialog → `POST saya/keputusan/{id}/upaya-administratif`
 * (409 `upaya_sudah_dicatat`, 422 `upaya_tidak_tersedia`; CR-409: sesudah batas P07 tetap dicatat + `peringatan`). Keputusan diambil dari `GET saya/keputusan/{id}`
 * (CR-270); batas pengajuan menyebut lama P07 dari server.
 */
import { computed, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'

import { isApiError } from '@/lib/axios'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBadge, UiButton, UiCard, UiCheckbox, UiContentSkeleton, UiFileField, UiNotice, UiStateMessage, UiTextarea, UiTextField, useToast } from '@/shared/ui'

import { EKSTENSI_BUKTI, EKSTENSI_SALINAN, MAKS_ALASAN_UPAYA, PERNYATAAN_UPAYA } from '../constants'
import { formatTanggal, hariIniLokal, kalimatDiajukanKepada, labelJenisUpaya, periksaUpaya } from '../kasus'
import { disiplinService, galatKolom, kodeGalat, pesanGalat } from '../services/disiplin.service'
import type { IsianUpayaSaya, KeputusanSaya } from '../types'

const props = defineProps<{ idKasus: number | null }>()

const router = useRouter()
const toast = useToast()
const hariIni = hariIniLokal()

const item = ref<KeputusanSaya | null>(null)
const memuat = ref(true)
const galatMuat = ref('')
const isian = reactive<IsianUpayaSaya>({ tgl_pengajuan: hariIni, salinan_surat: null, tanda_terima: null, alasan: '', pernyataan: false })
const galat = ref<Record<string, string>>({})
const galatUmum = ref('')
const konfirmasi = ref(false)
const mengirim = ref(false)

const upaya = computed(() => item.value?.upaya ?? null)
const jenis = computed(() => labelJenisUpaya(upaya.value?.jenis))
const banding = computed(() => upaya.value?.jenis === 'banding')

async function muat(): Promise<void> {
  if (props.idKasus === null) {
    memuat.value = false
    return
  }
  try {
    // CR-270: satu keputusan lewat `GET saya/keputusan/{id}` (menggantikan asumsi 5 MAKE-509); 404 → "tidak ditemukan".
    item.value = await disiplinService.keputusanSayaSatu(props.idKasus)
  } catch (err) {
    if (isApiError(err) && err.status === 404) item.value = null
    else galatMuat.value = pesanGalat(err, 'Keputusan gagal dimuat.')
  } finally {
    memuat.value = false
  }
}

function ajukan(): void {
  galatUmum.value = ''
  galat.value = periksaUpaya(isian, hariIni)
  if (Object.keys(galat.value).length === 0) konfirmasi.value = true
}

async function kirim(): Promise<void> {
  if (!item.value) return
  mengirim.value = true
  try {
    const hasil = await disiplinService.catatUpaya(item.value.id, isian)
    konfirmasi.value = false
    toast.success(`Pengajuan ${jenis.value.toLowerCase()} dicatat. Biro SDMO akan memantau putusannya.`)
    // CR-409 (butir G): pengajuan di luar ketentuan tetap dicatat; peringatan server ditampilkan sebagai toast peringatan.
    for (const p of hasil.peringatan ?? []) toast.warning(p.pesan)
    void router.push({ name: 'disiplin-keputusan' })
  } catch (err) {
    konfirmasi.value = false
    galat.value = galatKolom(err)
    galatUmum.value = pesanGalat(err, 'Pengajuan gagal dicatat.')
    if (kodeGalat(err) === 'upaya_sudah_dicatat' || kodeGalat(err) === 'upaya_tidak_tersedia') await muat()
  } finally {
    mengirim.value = false
  }
}

onMounted(muat)
</script>

<template>
  <RedesignShell>
    <section class="flex flex-col gap-4" data-testid="disiplin-catat-upaya">
      <div>
        <UiButton variant="secondary" appearance="ghost" size="sm" :to="{ name: 'disiplin-keputusan' }" data-testid="disiplin-upaya-kembali">← Kembali ke Keputusan Saya</UiButton>
      </div>

      <UiContentSkeleton v-if="memuat" />
      <UiNotice v-else-if="galatMuat" tone="danger">{{ galatMuat }}</UiNotice>
      <UiStateMessage v-else-if="!item || !upaya" type="no-data" title="Keputusan tidak ditemukan" description="Keputusan tidak ada atau bukan milik Anda." />

      <template v-else>
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h1 class="text-xl font-semibold text-slate-900">Catat Pengajuan {{ jenis }}</h1>
            <p class="text-sm text-v5-text-secondary">Upaya administratif atas keputusan {{ item.nomor }}.</p>
          </div>
          <UiBadge v-if="upaya.batas" tone="warning" data-testid="disiplin-upaya-batas">
            Batas {{ formatTanggal(upaya.batas) }}{{ upaya.sisa_hari_kerja !== null ? ` · sisa ${upaya.sisa_hari_kerja} HK` : '' }}
          </UiBadge>
        </div>

        <UiNotice v-if="!upaya.bisa_dicatat" tone="warning" data-testid="disiplin-upaya-tidak-bisa">{{ upaya.alasan_tidak_bisa }}</UiNotice>
        <UiNotice v-else-if="upaya.masa_lewat" tone="warning" data-testid="disiplin-upaya-lewat-batas">
          Masa pengajuan {{ jenis.toLowerCase() }} sudah berakhir {{ formatTanggal(upaya.batas) }}. Pengajuan tetap dapat dicatat sesuai dokumen;
          pemutus dapat menetapkan tidak dapat diterima.
        </UiNotice>

        <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
          <UiCard>
            <form class="flex flex-col gap-4" novalidate data-testid="disiplin-upaya-form" @submit.prevent="ajukan">
              <UiNotice tone="info" title="Pengajuan resmi dilakukan di luar sistem.">
                {{ kalimatDiajukanKepada(item) }} Pencatatan di sini dipakai Biro SDMO untuk memantau dan menyesuaikan tanggal berlaku keputusan.
              </UiNotice>
              <UiNotice v-if="galatUmum" tone="danger" data-testid="disiplin-upaya-galat">{{ galatUmum }}</UiNotice>
              <div class="grid gap-4 sm:grid-cols-2">
                <UiTextField
                  v-model="isian.tgl_pengajuan"
                  type="date"
                  label="Tanggal pengajuan"
                  :min="item.penyampaian.tgl_diterima ?? undefined"
                  :max="hariIni"
                  required
                  :state="galat.tgl_pengajuan ? 'error' : 'default'"
                  :help-text="galat.tgl_pengajuan ?? `Tanggal surat diterima ${banding ? 'BPASN' : 'pejabat'}, sesuai tanda terima`"
                  data-testid="disiplin-upaya-tgl"
                />
                <div class="text-sm">
                  <p class="text-slate-500">Ditujukan kepada</p>
                  <p class="font-medium text-slate-900" data-testid="disiplin-upaya-pemutus">{{ upaya.pemutus ?? '—' }}</p>
                </div>
              </div>
              <div>
                <UiFileField
                  :label="`Salinan surat ${jenis.toLowerCase()} yang diajukan`"
                  :allowed="EKSTENSI_SALINAN"
                  :max-mb="10"
                  hint="Wajib · PDF · maks. 10 MB · diperiksa otomatis"
                  appearance="dropzone"
                  data-testid="disiplin-upaya-surat"
                  @change="isian.salinan_surat = $event"
                />
                <p v-if="galat.salinan_surat" class="mt-1 text-sm text-red-700" role="alert" data-testid="disiplin-upaya-galat-surat">{{ galat.salinan_surat }}</p>
              </div>
              <div>
                <UiFileField
                  label="Tanda terima atau bukti pengiriman"
                  :allowed="EKSTENSI_BUKTI"
                  :max-mb="10"
                  hint="Wajib · PDF, JPG, atau PNG · maks. 10 MB"
                  appearance="dropzone"
                  data-testid="disiplin-upaya-terima"
                  @change="isian.tanda_terima = $event"
                />
                <p v-if="galat.tanda_terima" class="mt-1 text-sm text-red-700" role="alert" data-testid="disiplin-upaya-galat-terima">{{ galat.tanda_terima }}</p>
              </div>
              <UiTextarea
                v-model="isian.alasan"
                label="Ringkasan alasan (opsional)"
                :placeholder="`Bagian keputusan yang Anda ajukan ${banding ? 'banding' : 'keberatan'} dan alasannya.`"
                :max-chars="MAKS_ALASAN_UPAYA"
                :rows="3"
                :error="galat.alasan"
                testid="disiplin-upaya-alasan"
              />
              <div>
                <UiCheckbox v-model="isian.pernyataan" :label="PERNYATAAN_UPAYA" :invalid="!!galat.pernyataan" data-testid="disiplin-upaya-pernyataan" />
                <p v-if="galat.pernyataan" class="mt-1 text-sm text-red-700" role="alert" data-testid="disiplin-upaya-galat-pernyataan">{{ galat.pernyataan }}</p>
              </div>
              <div class="flex justify-end gap-2">
                <UiButton variant="secondary" appearance="outline" :to="{ name: 'disiplin-keputusan' }">Batal</UiButton>
                <UiButton type="submit" :disabled="!upaya.bisa_dicatat || mengirim" data-testid="disiplin-upaya-kirim">Catat pengajuan</UiButton>
              </div>
            </form>
          </UiCard>
          <aside class="flex flex-col gap-4">
            <UiCard title="Keputusan yang diajukan">
              <dl class="grid gap-2 text-sm">
                <div>
                  <dt class="text-xs text-slate-500">Hukuman</dt>
                  <dd class="text-slate-900">{{ item.hukuman?.nama ?? '—' }}</dd>
                </div>
                <div>
                  <dt class="text-xs text-slate-500">Nomor keputusan</dt>
                  <dd class="text-slate-900">{{ item.keputusan.nomor ?? '—' }}</dd>
                </div>
                <div>
                  <dt class="text-xs text-slate-500">Diterima</dt>
                  <dd class="text-slate-900">{{ formatTanggal(item.penyampaian.tgl_diterima) }}</dd>
                </div>
                <div>
                  <dt class="text-xs text-slate-500">Batas pengajuan</dt>
                  <dd class="text-slate-900" data-testid="disiplin-upaya-batas-pengajuan">
                    {{ formatTanggal(upaya.batas) }}<template v-if="upaya.lama_hari_kerja"> · {{ upaya.lama_hari_kerja }} hari kerja</template>
                  </dd>
                </div>
              </dl>
            </UiCard>
            <UiNotice tone="info" title="Setelah dicatat">
              Keputusan belum berlaku sampai ada putusan.
              {{
                banding
                  ? 'BPASN memutus paling lama 65 hari kerja (PP 79/2021 Ps 13).'
                  : 'Pejabat memutus paling lama 21 hari kerja; bila lewat, Anda dapat menggugat ke PTUN (PP 79/2021 Ps 5 dan Ps 8).'
              }}
              Putusan tampil di Keputusan Saya.
            </UiNotice>
          </aside>
        </div>
      </template>

      <ConfirmDialog
        v-model:open="konfirmasi"
        :title="`Catat pengajuan ${jenis.toLowerCase()}?`"
        description="Pengajuan dicatat sekali dan tidak dapat diubah. Biro SDMO menerima pemberitahuan dan keputusan belum berlaku sampai ada putusan."
        confirm-label="Ya, catat"
        :loading="mengirim"
        keep-open
        @confirm="kirim"
      />
    </section>
  </RedesignShell>
</template>
