<script setup lang="ts">
/**
 * Dialog tambah/ubah jenis hukuman (PRD §7.10; kontrak MAKE-503 "Pengaturan — jenis hukuman"; A). Kolom terkunci (dipakai
 * kasus, K-5 = A; `kolom_terkunci`) tampil nonaktif dengan tooltip "Sudah dipakai kasus" pada pembungkus yang bisa difokus.
 * Galat 422 per kolom (termasuk `jenis_terkunci`, `jenis_duplikat`) tampil di isiannya. Simpan lewat ConfirmDialog.
 */
import { computed, reactive, ref, watch } from 'vue'

import { masterService } from '@/features/master-data/services/master.service'
import ConfirmDialog from '@/shared/components/ConfirmDialog.vue'
import { UiButton, UiCheckbox, UiFormDialog, UiNotice, UiSelect, UiTextField, UiTextarea, UiTooltip } from '@/shared/ui'

import { ALASAN_KOLOM_TERKUNCI, LABEL_KELOMPOK_HUKUMAN, LABEL_TINGKAT_HUKUMAN, LABEL_UNTUK_HUKUMAN, LABEL_UPAYA_HUKUMAN } from '../../constants'
import { disiplinService, galatKolom, kodeGalat, pesanGalat } from '../../services/disiplin.service'
import type { IsianJenisHukuman, JenisHukumanAdmin } from '../../types'

const props = defineProps<{ open: boolean; jenis: JenisHukumanAdmin | null }>()
const emit = defineEmits<{ 'update:open': [v: boolean]; tersimpan: [j: JenisHukumanAdmin] }>()

const opsi = (label: Record<string, string>) => Object.entries(label).map(([value, l]) => ({ value, label: l }))
const OPSI_UNTUK = opsi(LABEL_UNTUK_HUKUMAN)
const OPSI_TINGKAT = opsi(LABEL_TINGKAT_HUKUMAN)
const OPSI_KELOMPOK = [{ value: '', label: 'Tidak ada' }, ...opsi(LABEL_KELOMPOK_HUKUMAN)]
const OPSI_UPAYA = opsi(LABEL_UPAYA_HUKUMAN)

interface Draf {
  untuk: string
  tingkat: string
  kelompok: string
  nama: string
  dasar: string
  masa_bulan: string
  persen_tunkin: string
  upaya: string
  blokir_kgb_pangkat: boolean
  blokir_promosi: boolean
  berdampak_keuangan: boolean
  keterangan_keuangan: string
  pemberhentian: boolean
  id_jenis_hukdis: string
  order: string
}

const draf = reactive<Draf>(kosong())
/** Akses isian teks per kunci untuk isian yang dirender dari daftar (objek reaktif yang sama dengan `draf`). */
const nilai = draf as unknown as Record<string, string>
const galat = ref<Record<string, string>>({})
const galatUmum = ref('')
const konfirmasi = ref(false)
const menyimpan = ref(false)
const opsiHukdis = ref<{ value: string; label: string }[]>([{ value: '', label: 'Belum dipetakan' }])

function kosong(): Draf {
  return {
    untuk: 'PNS',
    tingkat: 'ringan',
    kelompok: '',
    nama: '',
    dasar: '',
    masa_bulan: '0',
    persen_tunkin: '',
    upaya: 'keberatan',
    blokir_kgb_pangkat: false,
    blokir_promosi: false,
    berdampak_keuangan: false,
    keterangan_keuangan: '',
    pemberhentian: false,
    id_jenis_hukdis: '',
    order: '1',
  }
}

watch(
  () => props.open,
  async (buka) => {
    if (!buka) return
    galat.value = {}
    galatUmum.value = ''
    const j = props.jenis
    Object.assign(
      draf,
      j
        ? {
            untuk: j.untuk,
            tingkat: j.tingkat,
            kelompok: j.kelompok ?? '',
            nama: j.nama,
            dasar: j.dasar,
            masa_bulan: String(j.masa_bulan ?? 0),
            persen_tunkin: j.persen_tunkin === null ? '' : String(j.persen_tunkin),
            upaya: j.upaya,
            blokir_kgb_pangkat: j.blokir_kgb_pangkat,
            blokir_promosi: j.blokir_promosi,
            berdampak_keuangan: j.berdampak_keuangan,
            keterangan_keuangan: j.keterangan_keuangan ?? '',
            pemberhentian: j.pemberhentian,
            id_jenis_hukdis: j.id_jenis_hukdis === null ? '' : String(j.id_jenis_hukdis),
            order: String(j.order),
          }
        : kosong(),
    )
    if (opsiHukdis.value.length === 1) {
      try {
        const daftar = await masterService.options('jenis-hukdis')
        opsiHukdis.value = [{ value: '', label: 'Belum dipetakan' }, ...daftar.map((o) => ({ value: o.id, label: o.nama }))]
      } catch {
        // Pemetaan tetap bisa dikosongkan; nilai lama dipertahankan server bila tidak dikirim.
      }
    }
  },
  { immediate: true },
)

const terkunci = (kolom: string): boolean => props.jenis?.terkunci === true && props.jenis.kolom_terkunci.includes(kolom)
const kunciKolom = computed(() => new Set(props.jenis?.terkunci ? props.jenis.kolom_terkunci : []))

function periksa(): boolean {
  const g: Record<string, string> = {}
  if (!draf.nama.trim()) g.nama = 'Jenis hukuman wajib diisi.'
  if (!draf.dasar.trim()) g.dasar = 'Dasar hukum wajib diisi.'
  if (!/^\d+$/.test(draf.masa_bulan.trim()) || Number(draf.masa_bulan) > 255) g.masa_bulan = 'Masa hukuman 0–255 bulan.'
  if (draf.persen_tunkin.trim() !== '' && (!/^\d+$/.test(draf.persen_tunkin.trim()) || Number(draf.persen_tunkin) < 1 || Number(draf.persen_tunkin) > 100))
    g.persen_tunkin = 'Potongan tunjangan kinerja 1–100%, atau kosong.'
  if (!/^\d+$/.test(draf.order.trim()) || Number(draf.order) < 1) g.order = 'Urutan minimal 1.'
  galat.value = g
  return Object.keys(g).length === 0
}

function minta(): void {
  if (periksa()) konfirmasi.value = true
}

function body(): IsianJenisHukuman {
  const b: IsianJenisHukuman = {
    untuk: draf.untuk as IsianJenisHukuman['untuk'],
    tingkat: draf.tingkat as IsianJenisHukuman['tingkat'],
    kelompok: draf.kelompok === '' ? null : (draf.kelompok as IsianJenisHukuman['kelompok']),
    nama: draf.nama.trim(),
    dasar: draf.dasar.trim(),
    masa_bulan: Number(draf.masa_bulan),
    persen_tunkin: draf.persen_tunkin.trim() === '' ? null : Number(draf.persen_tunkin),
    upaya: draf.upaya as IsianJenisHukuman['upaya'],
    blokir_kgb_pangkat: draf.blokir_kgb_pangkat,
    blokir_promosi: draf.blokir_promosi,
    berdampak_keuangan: draf.berdampak_keuangan,
    keterangan_keuangan: draf.keterangan_keuangan.trim() === '' ? null : draf.keterangan_keuangan.trim(),
    pemberhentian: draf.pemberhentian,
    id_jenis_hukdis: draf.id_jenis_hukdis === '' ? null : Number(draf.id_jenis_hukdis),
    order: Number(draf.order),
    status: props.jenis?.status ?? 1,
  }
  return b
}

async function simpan(): Promise<void> {
  menyimpan.value = true
  galatUmum.value = ''
  try {
    const hasil = await disiplinService.simpanJenisHukuman(props.jenis?.id ?? null, body())
    emit('tersimpan', hasil)
    emit('update:open', false)
  } catch (err) {
    galat.value = galatKolom(err)
    const kode = kodeGalat(err)
    if (kode === 'jenis_duplikat') galat.value = { ...galat.value, nama: galat.value.nama ?? pesanGalat(err, 'Jenis hukuman sudah ada.') }
    galatUmum.value = pesanGalat(err, 'Jenis hukuman gagal disimpan.')
  } finally {
    menyimpan.value = false
    konfirmasi.value = false
  }
}

const state = (k: string) => (galat.value[k] ? 'error' : 'default')
</script>

<template>
  <UiFormDialog
    :open="open"
    :title="jenis ? 'Ubah jenis hukuman' : 'Tambah jenis hukuman'"
    :description="jenis?.terkunci ? 'Jenis ini sudah dipakai kasus: nama, masa, persentase, tingkat, upaya, dan tanda pemblokiran tidak dapat diubah. Nonaktifkan lalu tambah jenis baru bila peraturan berubah.' : ''"
    size="lg"
    testid="disiplin-hukuman-dialog"
    @update:open="emit('update:open', $event)"
  >
    <div class="flex flex-col gap-4">
      <UiNotice v-if="galatUmum" tone="danger" data-testid="disiplin-hukuman-galat">{{ galatUmum }}</UiNotice>
      <div class="grid gap-4 sm:grid-cols-3">
        <template v-for="f in [
          { k: 'untuk', label: 'Untuk', opsi: OPSI_UNTUK },
          { k: 'tingkat', label: 'Tingkat', opsi: OPSI_TINGKAT },
          { k: 'kelompok', label: 'Kelompok', opsi: OPSI_KELOMPOK },
        ]" :key="f.k">
          <UiTooltip v-if="terkunci(f.k)" :content="ALASAN_KOLOM_TERKUNCI">
            <div tabindex="0" role="group" :aria-label="`${f.label}: terkunci, ${ALASAN_KOLOM_TERKUNCI.toLowerCase()}`" class="rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-tertiary">
              <UiSelect :model-value="nilai[f.k]" :options="f.opsi" :label="f.label" disabled :help-text="ALASAN_KOLOM_TERKUNCI" :data-testid="`disiplin-hukuman-${f.k}`" />
            </div>
          </UiTooltip>
          <UiSelect
            v-else
            v-model="nilai[f.k]"
            :options="f.opsi"
            :label="f.label"
            :help-text="galat[f.k] || (f.k === 'kelompok' ? 'Khusus PNS tingkat Sedang' : '')"
            :state="state(f.k)"
            :data-testid="`disiplin-hukuman-${f.k}`"
          />
        </template>
      </div>
      <template v-for="f in [
        { k: 'nama', label: 'Jenis hukuman', placeholder: 'Contoh: Pemotongan tunjangan kinerja 25% selama 6 bulan' },
      ]" :key="f.k">
        <UiTooltip v-if="terkunci(f.k)" :content="ALASAN_KOLOM_TERKUNCI">
          <div tabindex="0" role="group" :aria-label="`${f.label}: terkunci, ${ALASAN_KOLOM_TERKUNCI.toLowerCase()}`" class="rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-tertiary">
            <UiTextField :model-value="draf.nama" :label="f.label" disabled :help-text="ALASAN_KOLOM_TERKUNCI" data-testid="disiplin-hukuman-nama" />
          </div>
        </UiTooltip>
        <UiTextField v-else v-model="draf.nama" :label="f.label" :placeholder="f.placeholder" required :max-chars="255" :help-text="galat.nama" :state="state('nama')" data-testid="disiplin-hukuman-nama" />
      </template>
      <UiTextField v-model="draf.dasar" label="Dasar hukum" placeholder="Contoh: PP .../20.. Ps ... ayat ..." required :max-chars="255" :help-text="galat.dasar" :state="state('dasar')" data-testid="disiplin-hukuman-dasar" />
      <div class="grid gap-4 sm:grid-cols-3">
        <template v-for="f in [
          { k: 'masa_bulan', label: 'Masa hukuman (bulan)', hint: '0 bila tidak bermasa' },
          { k: 'persen_tunkin', label: 'Potongan tunjangan kinerja (%)', hint: 'Kosongkan bila tidak ada' },
        ]" :key="f.k">
          <UiTooltip v-if="terkunci(f.k)" :content="ALASAN_KOLOM_TERKUNCI">
            <div tabindex="0" role="group" :aria-label="`${f.label}: terkunci, ${ALASAN_KOLOM_TERKUNCI.toLowerCase()}`" class="rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-tertiary">
              <UiTextField :model-value="nilai[f.k]" :label="f.label" disabled :help-text="ALASAN_KOLOM_TERKUNCI" :data-testid="`disiplin-hukuman-${f.k}`" />
            </div>
          </UiTooltip>
          <UiTextField
            v-else
            v-model="nilai[f.k]"
            inputmode="numeric"
            :label="f.label"
            :help-text="galat[f.k] || f.hint"
            :state="state(f.k)"
            :data-testid="`disiplin-hukuman-${f.k}`"
          />
        </template>
        <UiTooltip v-if="terkunci('upaya')" :content="ALASAN_KOLOM_TERKUNCI">
          <div tabindex="0" role="group" :aria-label="`Upaya administratif: terkunci, ${ALASAN_KOLOM_TERKUNCI.toLowerCase()}`" class="rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-tertiary">
            <UiSelect :model-value="draf.upaya" :options="OPSI_UPAYA" label="Upaya administratif" disabled :help-text="ALASAN_KOLOM_TERKUNCI" data-testid="disiplin-hukuman-upaya" />
          </div>
        </UiTooltip>
        <UiSelect v-else v-model="draf.upaya" :options="OPSI_UPAYA" label="Upaya administratif" :help-text="galat.upaya" :state="state('upaya')" data-testid="disiplin-hukuman-upaya" />
      </div>
      <fieldset class="flex flex-wrap gap-x-6 gap-y-2" data-testid="disiplin-hukuman-tanda">
        <legend class="mb-1 text-[0.8125rem] text-v5-text">Dampak</legend>
        <UiCheckbox v-model="draf.blokir_kgb_pangkat" label="Blokir KGB dan kenaikan pangkat" :disabled="kunciKolom.has('blokir_kgb_pangkat')" />
        <UiCheckbox v-model="draf.blokir_promosi" label="Blokir promosi/mutasi" :disabled="kunciKolom.has('blokir_promosi')" />
        <UiCheckbox v-model="draf.berdampak_keuangan" label="Dampak keuangan" :disabled="kunciKolom.has('berdampak_keuangan')" />
        <UiCheckbox v-model="draf.pemberhentian" label="Pemberhentian" :disabled="kunciKolom.has('pemberhentian')" />
        <p v-if="kunciKolom.size" class="w-full text-xs text-slate-500">Tanda yang nonaktif: {{ ALASAN_KOLOM_TERKUNCI.toLowerCase() }}.</p>
      </fieldset>
      <UiTextarea
        v-model="draf.keterangan_keuangan"
        label="Keterangan dampak keuangan"
        :rows="2"
        :error="galat.keterangan_keuangan"
        hint="Opsional, mis. dasar perhitungan potongan."
        data-testid="disiplin-hukuman-keterangan"
      />
      <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_10rem]">
        <UiSelect
          v-model="draf.id_jenis_hukdis"
          :options="opsiHukdis"
          label="Pemetaan ke jenis hukdis SIMPEG (riwayat Tahap 7)"
          searchable
          :help-text="galat.id_jenis_hukdis || 'Wajib dipetakan sebelum dipakai di Tahap 7 (K-28).'"
          :state="state('id_jenis_hukdis')"
          data-testid="disiplin-hukuman-hukdis"
        />
        <UiTextField v-model="draf.order" inputmode="numeric" label="Urutan" :help-text="galat.order" :state="state('order')" data-testid="disiplin-hukuman-order" />
      </div>
    </div>
    <template #footer>
      <UiButton variant="secondary" @click="emit('update:open', false)">Batal</UiButton>
      <UiButton :loading="menyimpan" data-testid="disiplin-hukuman-simpan" @click="minta">{{ jenis ? 'Simpan perubahan' : 'Tambah jenis hukuman' }}</UiButton>
    </template>
  </UiFormDialog>
  <ConfirmDialog
    v-model:open="konfirmasi"
    :title="jenis ? 'Simpan perubahan jenis hukuman?' : 'Tambah jenis hukuman?'"
    :description="jenis ? 'Perubahan langsung berlaku untuk pilihan Tahap 5 dan tercatat di Jejak Audit.' : 'Jenis hukuman baru akan ditambahkan dan langsung tersedia di pilihan Tahap 5.'"
    :loading="menyimpan"
    keep-open
    @confirm="simpan"
  />
</template>
