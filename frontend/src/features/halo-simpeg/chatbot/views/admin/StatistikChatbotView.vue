<script setup lang="ts">
/**
 * Chatbot Manager → Statistik (role 1; PRD Fase 8 v1.1 §7.10.5; `dev:V/dashboard_statistik.php:44-110`): KPI (total chat, chat
 * hari ini WIB, rata-rata skor semua log dan log cocok, 4 desimal), kepuasan (membantu, tidak membantu, total, persen puas 1
 * desimal), dan tiga tabel top-10. QnA yang sudah tidak ada tampil `#id`. Semua teks ter-escape (tanpa `v-html`, A12).
 * CR-371: tanpa frame Figma, mengikuti pola V5 CR-367.
 */
import { MessageSquare, MessagesSquare, RotateCw, Target, ThumbsUp } from 'lucide-vue-next'
import { computed, onMounted, ref } from 'vue'

import { isApiError } from '@/lib/axios'
import { UiButton, UiCard, UiContentSkeleton, UiStateMessage, UiStatTile, tipeStateGalat } from '@/shared/ui'

import { JUDUL_HALAMAN_CLASS, SUB_JUDUL_CLASS, TABEL_CLASS, TD_CLASS as TD, TH_CLASS as TH } from '../../../tampilan'
import { statistikChatbotService } from '../../services/chatbot.service'
import type { StatistikChatbot } from '../../types'

const data = ref<StatistikChatbot | null>(null)
const memuat = ref(false)
const failure = ref('')
const jenisGalat = ref<'offline' | 'error'>('error')

const des = (n: number, d: number): string => n.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d })
const bulat = (n: number): string => n.toLocaleString('id-ID')
const qna = (r: { id_qna: number; pertanyaan: string | null }): string => r.pertanyaan ?? `#${r.id_qna}`

const tabel = computed(() =>
  data.value
    ? [
        { key: 'pesan', judul: 'Top 10 pesan paling sering', kolom: 'Pesan', baris: data.value.top_pesan.map((r) => ({ teks: r.pesan_user, jumlah: r.jumlah })) },
        { key: 'cocok', judul: 'Top 10 QnA paling sering cocok', kolom: 'QnA', baris: data.value.top_qna_cocok.map((r) => ({ teks: qna(r), jumlah: r.jumlah })) },
        { key: 'negatif', judul: 'Top 10 QnA dengan 👎 terbanyak', kolom: 'QnA', baris: data.value.top_qna_negatif.map((r) => ({ teks: qna(r), jumlah: r.jumlah })) },
      ]
    : [],
)

async function muat(): Promise<void> {
  memuat.value = true
  failure.value = ''
  try {
    data.value = await statistikChatbotService.statistik()
  } catch (e) {
    jenisGalat.value = tipeStateGalat(e)
    failure.value = isApiError(e) ? e.message : 'Gagal memuat statistik chatbot.'
  } finally {
    memuat.value = false
  }
}

onMounted(() => void muat())
</script>

<template>
  <section class="flex flex-col gap-4" data-testid="chatbot-statistik-page">
    <div>
      <h1 :class="JUDUL_HALAMAN_CLASS">Statistik Chatbot</h1>
      <p :class="SUB_JUDUL_CLASS">Chatbot Manager · ringkasan interaksi pegawai dengan Vanya (waktu WIB)</p>
    </div>

    <UiCard v-if="failure" glass data-testid="chatbot-statistik-galat">
      <UiStateMessage :type="jenisGalat" :description="failure">
        <template #actions>
          <UiButton variant="secondary" data-testid="chatbot-statistik-coba-lagi" @click="muat"><RotateCw class="h-4 w-4" aria-hidden="true" /> Coba lagi</UiButton>
        </template>
      </UiStateMessage>
    </UiCard>
    <UiContentSkeleton v-if="memuat" varian="statistik" />

    <template v-if="data">
      <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-testid="chatbot-statistik-kpi">
        <UiStatTile appearance="v5" label="Total chat" :value="bulat(data.kpi.total_chat)" :icon="MessagesSquare" />
        <UiStatTile appearance="v5" label="Chat hari ini" :value="bulat(data.kpi.chat_hari_ini)" :icon="MessageSquare" tone="info" />
        <UiStatTile appearance="v5" label="Rata-rata skor" :value="des(data.kpi.rata_skor, 4)" :hint="`Log cocok: ${des(data.kpi.rata_skor_cocok, 4)}`" :icon="Target" tone="warning" />
        <UiStatTile appearance="v5"
          label="Kepuasan"
          :value="`${des(data.kepuasan.persen_puas, 1)}%`"
          :hint="`${bulat(data.kepuasan.membantu)} membantu · ${bulat(data.kepuasan.tidak_membantu)} tidak membantu · ${bulat(data.kepuasan.total)} penilaian`"
          :icon="ThumbsUp"
          tone="success"
        />
      </div>

      <div class="grid gap-4 xl:grid-cols-3">
        <UiCard v-for="t in tabel" :key="t.key" :title="t.judul" glass flush :data-testid="`chatbot-statistik-${t.key}`">
          <div class="scrollbar-slim overflow-x-auto px-5 pb-4">
          <table :class="TABEL_CLASS">
            <thead class="text-left">
              <tr>
                <th :class="[TH, 'w-12']">No</th>
                <th :class="TH">{{ t.kolom }}</th>
                <th :class="[TH, 'text-right']">Jumlah</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-v5-border-subtle">
              <tr v-if="t.baris.length === 0">
                <td colspan="3" class="p-0"><div class="isi-kosong px-4 py-6 text-center text-v5-text-muted">Belum ada data.</div></td>
              </tr>
              <tr v-for="(b, i) in t.baris" :key="i">
                <td :class="[TD, 'text-v5-text-secondary']">{{ i + 1 }}</td>
                <td :class="[TD, 'break-words text-v5-text']">{{ b.teks }}</td>
                <td :class="[TD, 'text-right tabular-nums']">{{ bulat(b.jumlah) }}</td>
              </tr>
            </tbody>
          </table>
          </div>
        </UiCard>
      </div>
    </template>
  </section>
</template>
