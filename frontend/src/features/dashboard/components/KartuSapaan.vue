<script setup lang="ts">
/**
 * Kartu sapaan Beranda (CR-343; Figma Opsi 4 "Card · Sapaan" `3179:224567`): kartu navy dengan dua lingkaran dekor, chip
 * peran, ikon sapaan, lalu teks sapaan. Teks "Selamat datang, …" + "Anda masuk sebagai …" memuat nama, nama role, dan nama
 * satker, bukan username/kode (CR-390);
 * `data-testid="home-role"` dipertahankan (MTC-001). `ringkas` = varian pendek selebar halaman untuk keluarga admin
 * (frame admin tidak punya kartu sapaan).
 */
import { Hand, UserRound } from 'lucide-vue-next'

import { useAuthStore } from '@/features/auth/stores/auth.store'
import { ROLE_LABELS } from '@/features/auth/types'

withDefaults(defineProps<{ ringkas?: boolean }>(), { ringkas: false })

const auth = useAuthStore()
</script>

<template>
  <section
    class="relative flex overflow-hidden rounded-v5-xl border border-v5-border bg-brand-primary p-6 text-white"
    :class="ringkas ? 'flex-wrap items-center justify-between gap-4' : 'min-h-[16.25rem] flex-col justify-between gap-6'"
    data-testid="beranda-sapaan"
  >
    <span class="pointer-events-none absolute -right-14 -top-[4.5rem] h-[11.875rem] w-[11.875rem] rounded-full bg-white/10" aria-hidden="true" />
    <span v-if="!ringkas" class="pointer-events-none absolute -bottom-7 -right-7 h-[7.5rem] w-[7.5rem] rounded-full bg-white/[0.06]" aria-hidden="true" />

    <div class="relative flex items-center justify-between gap-3" :class="ringkas ? 'order-2' : ''">
      <span v-if="auth.role" class="inline-flex items-center gap-1.5 rounded-full bg-white/[0.18] py-1 pl-2.5 pr-3 text-[0.8125rem] font-medium leading-5 tracking-[-0.05px]">
        <UserRound class="h-3.5 w-3.5" aria-hidden="true" />
        {{ ROLE_LABELS[auth.role] }}
      </span>
      <span v-if="!ringkas" class="inline-flex h-12 w-12 items-center justify-center rounded-full bg-white/20" aria-hidden="true">
        <Hand class="h-6 w-6" />
      </span>
    </div>

    <div class="relative flex min-w-0 flex-col gap-0.5">
      <h1 class="break-words font-semibold tracking-[-0.45px]" :class="ringkas ? 'text-[1.375rem] leading-[1.875rem]' : 'text-[1.75rem] leading-[1.875rem]'">
        Selamat datang, {{ auth.user?.name || auth.user?.username }}
      </h1>
      <p class="text-[0.8125rem] leading-5 tracking-[-0.05px] text-white/80">
        Anda masuk sebagai
        <span class="font-medium text-white" data-testid="home-role">{{ auth.role ? ROLE_LABELS[auth.role] : '' }}</span>
        <template v-if="auth.user?.nama_satker"> · {{ auth.user.nama_satker }}</template>
      </p>
    </div>
  </section>
</template>
