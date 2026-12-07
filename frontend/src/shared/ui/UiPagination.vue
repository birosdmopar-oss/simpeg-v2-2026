<script setup lang="ts">
/**
 * Paginasi tabel — "Menampilkan 1 sampai 10 dari 50 data" (CR-141) + tombol angka, halaman aktif biru penuh dan
 * halaman berikutnya bertanda biru muda (§4.1.4, §4.1.5, §4.2.3).
 *
 * CR-195 (V5): nomor halaman berbentuk pill, halaman aktif biru #4560E6 + `aria-current="page"`, tombol panah
 * lingkaran bertepi. Teks info tetap pola CR-141 ("… sampai … dari … data").
 * CR-197 (keputusan Horii 01-12): teks info berwarna teks sekunder V5 #48484D (bukan muted #636369) karena paginasi
 * sering berada langsung di atas latar ambient (muted hanya 4,25:1 di atas bercak biru).
 * CR-198 (U7, aditif) `disabled`: paginasi tetap tampil saat daftar memuat ulang, semua tombol nonaktif (+ aria-busy)
 * supaya tinggi kartu tidak melompat dan halaman tidak bisa diganti di tengah muat. R1 P1: nonaktif selama memuat
 * memakai `aria-disabled` + klik diabaikan (BUKAN atribut `disabled`), sehingga fokus keyboard tetap di tombol yang baru
 * ditekan dan tidak jatuh ke body. Atribut `disabled` asli hanya untuk batas halaman (pertama/terakhir).
 * CR-199 (catatan review CR-198): bila panah Sebelumnya/Berikutnya membawa ke halaman batas sehingga panah itu menjadi
 * `disabled`, fokus dipindah ke tombol halaman aktif supaya tidak jatuh ke body.
 *
 * Reusable.
 */
import { ChevronLeft, ChevronRight } from 'lucide-vue-next'
import { computed, nextTick, ref, watch } from 'vue'

const props = withDefaults(
  defineProps<{
    page: number
    perPage: number
    total: number
    /** Jumlah tombol angka maksimum yang ditampilkan. */
    window?: number
    /** CR-198 (U7): semua tombol nonaktif, mis. selama daftar memuat ulang. */
    disabled?: boolean
  }>(),
  { window: 5, disabled: false },
)

const emit = defineEmits<{ 'update:page': [page: number] }>()

const lastPage = computed(() => Math.max(1, Math.ceil(props.total / props.perPage)))
const from = computed(() => (props.total === 0 ? 0 : (props.page - 1) * props.perPage + 1))
const to = computed(() => Math.min(props.total, props.page * props.perPage))

const pages = computed(() => {
  const size = Math.min(props.window, lastPage.value)
  let start = Math.max(1, props.page - Math.floor(size / 2))
  if (start + size - 1 > lastPage.value) start = lastPage.value - size + 1
  return Array.from({ length: size }, (_, i) => start + i)
})

const navEl = ref<HTMLElement | null>(null)
/** Panah yang baru ditekan akan menjadi disabled di halaman tujuan (batas) → pindahkan fokus saat halaman berganti. */
let panahKeBatas = false

function go(page: number, panah = false): void {
  if (props.disabled) return
  if (page >= 1 && page <= lastPage.value && page !== props.page) {
    panahKeBatas = panah && (page === 1 || page === lastPage.value)
    emit('update:page', page)
  }
}

watch(
  () => props.page,
  async () => {
    if (!panahKeBatas) return
    panahKeBatas = false
    await nextTick()
    navEl.value?.querySelector<HTMLElement>('[aria-current="page"]')?.focus()
  },
)
</script>

<template>
  <div class="flex flex-wrap items-center justify-between gap-3">
    <p class="text-[0.8125rem] leading-5 text-v5-text-secondary" data-ui="pagination-info">Menampilkan {{ from }} sampai {{ to }} dari {{ total }} data</p>

    <nav ref="navEl" class="flex items-center gap-1.5" aria-label="Paginasi" :aria-busy="disabled || undefined" data-ui="pagination-nav">
      <button
        type="button"
        class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-v5-border bg-white text-v5-text-secondary transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 aria-disabled:cursor-not-allowed aria-disabled:opacity-40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
        :disabled="page <= 1"
        :aria-disabled="disabled || undefined"
        aria-label="Halaman sebelumnya"
        @click="go(page - 1, true)"
      >
        <ChevronLeft class="h-4 w-4" />
      </button>

      <button
        v-for="p in pages"
        :key="p"
        type="button"
        class="inline-flex h-9 min-w-9 items-center justify-center rounded-full px-2 text-[0.875rem] font-medium transition aria-disabled:cursor-not-allowed aria-disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
        :class="
          p === page
            ? 'bg-brand-tertiary text-white'
            : p === page + 1
              ? 'bg-brand-tertiary/10 text-brand-primary hover:bg-brand-tertiary/15'
              : 'text-v5-text hover:bg-slate-100'
        "
        :aria-current="p === page ? 'page' : undefined"
        :aria-disabled="disabled || undefined"
        @click="go(p)"
      >
        {{ p }}
      </button>

      <button
        type="button"
        class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-v5-border bg-white text-v5-text-secondary transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40 aria-disabled:cursor-not-allowed aria-disabled:opacity-40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-tertiary focus-visible:ring-offset-2"
        :disabled="page >= lastPage"
        :aria-disabled="disabled || undefined"
        aria-label="Halaman berikutnya"
        @click="go(page + 1, true)"
      >
        <ChevronRight class="h-4 w-4" />
      </button>
    </nav>
  </div>
</template>
