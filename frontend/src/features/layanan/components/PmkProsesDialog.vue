<script setup lang="ts">
/**
 * Dialog proses PMK oleh PIC (PRD §6.9.2): "Setujui" dan "Tolak" membungkus `ApprovalDialog` (alasan wajib saat Tolak,
 * ≤ 255 byte; tidak diubah); "Proses" (0 → 3, tanpa alasan) memakai dialog konfirmasi sederhana di sini. Emit
 * `confirm` `{ reason_note? }`; aksinya ditentukan pemanggil. Pemanggil menutup dialog setelah request berhasil.
 *
 * CR-252 (V5 Fase 4, Figma H-07): dialog "Proses" memakai kerangka `UiFormDialog size="sm"`; teks tidak berubah. Dialog
 * Setujui/Tolak tetap `ApprovalDialog` bersama (C-9).
 */
import ApprovalDialog from '@/shared/components/ApprovalDialog.vue'
import type { ApprovalPayload } from '@/shared/components/approvalActions'
import { UiButton, UiFormDialog, UiNotice } from '@/shared/ui'

import type { AksiProsesPmk } from '../types'

withDefaults(defineProps<{ open: boolean; aksi: AksiProsesPmk; subject?: string; loading?: boolean; error?: string }>(), {
  subject: '',
  loading: false,
  error: '',
})

const emit = defineEmits<{ 'update:open': [value: boolean]; confirm: [payload: { reason_note?: string }] }>()

function onApproval(payload: ApprovalPayload): void {
  emit('confirm', payload.reason_note ? { reason_note: payload.reason_note } : {})
}
</script>

<template>
  <UiFormDialog
    :tahan="loading"
    v-if="aksi === 'proses'"
    :open="open"
    :title="`Proses${subject ? ` ${subject}` : ''}`"
    description="Pengajuan ditandai sedang diproses PIC dan pemohon diberi tahu."
    size="sm"
    testid="pmk-proses-dialog"
    @update:open="(v) => (loading && !v ? undefined : emit('update:open', v))"
  >
    <UiNotice v-if="error" appearance="v5" tone="danger" data-testid="pmk-proses-error">{{ error }}</UiNotice>
    <template #footer="{ tutup: mintaTutup }">
      <UiButton type="button" appearance="soft" variant="secondary" :disabled="loading" @click="mintaTutup">Batal</UiButton>
      <UiButton type="button" :loading="loading" data-testid="pmk-proses-confirm" @click="emit('confirm', {})">Proses</UiButton>
    </template>
  </UiFormDialog>
  <ApprovalDialog
    v-else
    :open="open"
    :mode="aksi"
    :subject="subject"
    :loading="loading"
    :error="error"
    @update:open="emit('update:open', $event)"
    @confirm="onApproval"
  />
</template>
