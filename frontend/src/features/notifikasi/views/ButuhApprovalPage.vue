<script setup lang="ts">
/**
 * Halaman Notifikasi → Butuh Approval (`/notifikasi/butuh-approval`, CR-240 P5-b; legacy `need_approval`).
 * - Kartu grup non-antrean dari `GET notifikasi/butuh-approval` (`grup`): Konket/Berita (role 1/3), LKH/cuti/TB/IB/PMK
 *   (role 2), menaut `url_fe`. Grup `antrean` tidak dikartukan — isinya adalah tabel di bawahnya.
 * - Tabel terpadu `AntreanApprovalTabel` untuk role 1/3; role 2 hanya kartu grup (legacy `get_na_pns`).
 * - Muat ulang kartu saat angka ringkasan berubah (setelah Proses di tabel, badge turun); ringkasan yang baru pertama kali
 *   termuat (undefined → angka) tidak memicu muat kedua, dan respons lama tidak menimpa yang baru (token).
 */
import { ArrowRight } from 'lucide-vue-next'
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { Role } from '@/features/auth/types'
import { isApiError } from '@/lib/axios'
import RedesignShell from '@/shared/layouts/RedesignShell.vue'
import { UiBadge, UiCard, UiContentSkeleton, UiNotice } from '@/shared/ui'

import AntreanApprovalTabel from '../components/AntreanApprovalTabel.vue'
import { useRingkasanNotifikasi } from '../composables/useRingkasanNotifikasi'
import { notifikasiService } from '../services/notifikasi.service'
import type { GrupApproval } from '../types'

const auth = useAuthStore()
const { ringkasan } = useRingkasanNotifikasi()
const crumbs = [{ label: 'Beranda', to: { name: 'home' } }, { label: 'Notifikasi' }, { label: 'Butuh Approval' }]

const punyaTabel = computed(() => auth.role === Role.SUPER_ADMIN || auth.role === Role.ADMIN_SATKER)
const grup = ref<GrupApproval[]>([])
const memuat = ref(true)
const galat = ref('')

const kartu = computed(() => grup.value.filter((g) => g.kode !== 'antrean' && g.url_fe))

let token = 0

async function muat(): Promise<void> {
  const saya = ++token
  galat.value = ''
  try {
    const hasil = await notifikasiService.butuhApproval({ per_page: 1 })
    if (saya === token) grup.value = hasil.grup
  } catch (e) {
    if (saya === token) galat.value = isApiError(e) && e.message ? e.message : 'Antrean approval gagal dimuat.'
  } finally {
    if (saya === token) memuat.value = false
  }
}

onMounted(() => void muat())
watch(
  () => ringkasan.value?.butuh_approval,
  (_baru, lama) => {
    if (lama !== undefined) void muat()
  },
)
</script>

<template>
  <RedesignShell :breadcrumbs="crumbs">
    <!-- CR-265: `page-fill` di pembungkus (bukan di UiCard), hanya bila ada tabel. -->
    <div :class="punyaTabel ? 'page-fill flex flex-col' : ''">
    <UiCard glass title="Butuh Approval" :fill="punyaTabel" data-testid="butuh-approval-page">
      <UiNotice v-if="galat" tone="danger" class="mb-4">{{ galat }}</UiNotice>

      <UiContentSkeleton v-if="memuat" varian="daftar" class="py-4" />
      <ul v-else-if="kartu.length > 0" class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-testid="butuh-approval-grup">
        <li v-for="g in kartu" :key="g.kode">
          <RouterLink
            :to="g.url_fe as string"
            class="flex items-center justify-between gap-3 rounded-v5-lg border border-v5-border-subtle px-4 py-3 transition hover:border-brand-primary hover:bg-brand-primary/5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary"
            :data-testid="`butuh-approval-grup-${g.kode}`"
          >
            <span class="text-body1 font-medium text-v5-text">{{ g.label }}</span>
            <span class="flex items-center gap-2">
              <UiBadge tone="warning">{{ g.jumlah }}</UiBadge>
              <ArrowRight class="h-4 w-4 text-v5-text-muted" aria-hidden="true" />
            </span>
          </RouterLink>
        </li>
      </ul>
      <p v-else-if="!punyaTabel && !galat" class="py-10 text-center text-[0.8125rem] leading-5 text-v5-text-muted" data-testid="butuh-approval-empty">
        Tidak ada data yang menunggu persetujuan Anda.
      </p>

      <AntreanApprovalTabel v-if="punyaTabel" />
    </UiCard>
    </div>
  </RedesignShell>
</template>
