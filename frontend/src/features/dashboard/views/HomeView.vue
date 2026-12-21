<script setup lang="ts">
/**
 * Beranda per role (F-13, MAKE-087; PRD Fase 7 v2.0 §5.10, kepemilikan Jalur D Q7-46). Keluarga role ikut legacy
 * (`User.php:526-567`): admin 1/3/4/5/8 → `AdminDashboard`, pegawai 2/6/7 → `PegawaiDashboard`. Data dari
 * `GET api/v1/dashboard/ringkasan`; galat memuat tidak merusak halaman (sapaan tetap tampil).
 * `data-testid="home-role"` dipertahankan untuk MTC-001 ("redirect ke dashboard sesuai role").
 * M3: popup aktif (`PopupAktifDialog`, Jalur A) di akar halaman (sekali per sesi login, lewat antrean dialog) dan banner
 * (`BannerCarousel`) di bawah sapaan untuk SEMUA role (Q7-39; BE yang menyaring sasaran). Keduanya memuat data sendiri dan
 * tidak merender apa pun bila kosong/403/galat, jadi tidak bergantung pada ringkasan beranda. Selama `ACTIVE_PHASE <
 * FASE_KONTEN` keduanya tidak dipasang (tanpa request, `../fase.ts`).
 *
 * CR-343 (Figma Beranda Opsi 4 `3164:223786`, putusan Horii 21-12): keluarga pegawai = dua kolom (utama: banner + kartu;
 * kanan: kartu Sapaan navy + Presensi), keluarga admin = satu kolom TANPA kartu sapaan (langsung banner) — sapaan dan
 * `home-role` admin tetap ada sebagai teks khusus pembaca layar (MTC-001). Galat ringkasan → `UiStateMessage`.
 */
import { computed, onMounted, ref } from 'vue'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { ROLE_LABELS } from '@/features/auth/types'
import { BannerCarousel, PopupAktifDialog } from '@/features/konten'
import { isApiError } from '@/lib/axios'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiContentSkeleton, UiStateMessage } from '@/shared/ui'

import AdminDashboard from '../components/AdminDashboard.vue'
import KartuSapaan from '../components/KartuSapaan.vue'
import PegawaiDashboard from '../components/PegawaiDashboard.vue'
import { KONTEN_BERANDA_AKTIF } from '../fase'
import { berandaService } from '../services/beranda.service'
import { ADMIN_DASHBOARD_ROLES, type RingkasanAdmin, type RingkasanBeranda, type RingkasanPegawai } from '../types'

const auth = useAuthStore()

const ringkasan = ref<RingkasanBeranda | null>(null)
const loading = ref(false)
const error = ref('')

const keluargaAdmin = computed(() => auth.role !== null && ADMIN_DASHBOARD_ROLES.includes(auth.role))
const dataAdmin = computed<RingkasanAdmin | null>(() => (ringkasan.value?.keluarga === 'admin' ? ringkasan.value : null))
const dataPegawai = computed<RingkasanPegawai | null>(() => (ringkasan.value?.keluarga === 'pegawai' ? ringkasan.value : null))

async function load(): Promise<void> {
  loading.value = true
  error.value = ''
  try {
    ringkasan.value = await berandaService.ringkasan()
  } catch (err) {
    error.value = isApiError(err) ? err.message : 'Gagal memuat ringkasan beranda.'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  void load()
})
</script>

<template>
  <RedesignShell>
    <div class="flex flex-col gap-4" data-testid="beranda">
      <!-- Keluarga admin: tanpa kartu sapaan (frame Opsi 4); sapaan + peran tetap terbaca pembaca layar. -->
      <template v-if="keluargaAdmin">
        <div class="sr-only" data-testid="beranda-sapaan">
          <h1>Selamat datang, {{ auth.user?.username }}</h1>
          <p>
            Anda masuk sebagai
            <span data-testid="home-role">{{ auth.role ? `${auth.role} — ${ROLE_LABELS[auth.role]}` : '' }}</span>
            <template v-if="auth.user?.id_satker"> · Satker {{ auth.user.id_satker }}</template>
          </p>
        </div>
        <BannerCarousel v-if="KONTEN_BERANDA_AKTIF" />
        <UiStateMessage v-if="error" type="error" compact :title="error" data-testid="beranda-galat" />
        <UiContentSkeleton v-else-if="loading && !ringkasan" varian="statistik" label="Memuat ringkasan" data-testid="beranda-memuat" />
        <AdminDashboard v-if="dataAdmin" :ringkasan="dataAdmin" />
      </template>

      <PegawaiDashboard v-else :ringkasan="dataPegawai">
        <template #sapaan><KartuSapaan /></template>
        <template #atas>
          <BannerCarousel v-if="KONTEN_BERANDA_AKTIF" />
          <UiStateMessage v-if="error" type="error" compact :title="error" data-testid="beranda-galat" />
          <UiContentSkeleton v-else-if="loading && !ringkasan" varian="statistik" label="Memuat ringkasan" data-testid="beranda-memuat" />
        </template>
      </PegawaiDashboard>
    </div>
    <PopupAktifDialog v-if="KONTEN_BERANDA_AKTIF" />
  </RedesignShell>
</template>
