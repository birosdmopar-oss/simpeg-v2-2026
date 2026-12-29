/**
 * PegawaiPicker (CR-234 R1 P1): mengetik ulang setelah memilih melepas pilihan (`pilih('')`) TANPA memasang ulang kotak
 * cari (fokus & ketikan tetap, pencarian tetap berjalan); induk mengosongkan `nip` dari luar → kotak ikut kosong.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { defineComponent, h, ref } from 'vue'

vi.mock('@/features/kepegawaian/services/pegawai.service', () => ({ pegawaiService: { list: vi.fn() } }))

import { pegawaiService } from '@/features/kepegawaian/services/pegawai.service'

import PegawaiPicker from '../components/PegawaiPicker.vue'

const list = vi.mocked(pegawaiService.list)
const LABEL = '000000000000000001 — Budi Contoh'

beforeEach(() => {
  vi.useFakeTimers()
  list.mockReset()
  list.mockResolvedValue({ items: [{ nip: '000000000000000001', nama: 'Budi Contoh', glr_awal: null, glr_akhir: null }], total: 1, page: 1, per_page: 10 } as never)
})
afterEach(() => {
  vi.useRealTimers()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

function pasangInduk() {
  const nip = ref('')
  const Induk = defineComponent({
    setup: () => () => h(PegawaiPicker, { nip: nip.value, onPilih: (v: string) => (nip.value = v) }),
  })
  const w = mount(Induk, { attachTo: document.body })
  return { w, nip }
}

async function pilihBudi(w: ReturnType<typeof pasangInduk>['w']) {
  const input = w.get('[data-testid="pegawai-picker"] input')
  ;(input.element as HTMLInputElement).focus()
  await input.setValue('budi')
  await vi.advanceTimersByTimeAsync(301)
  await flushPromises()
  document.body.querySelector<HTMLElement>('[role="listbox"] [role="option"]')!.click()
  await flushPromises()
  return input
}

describe('PegawaiPicker (R1 P1)', () => {
  it('CR-389: nama pegawai terpilih tetap terbaca di bawah kotak cari', async () => {
    const { w } = pasangInduk()
    await pilihBudi(w)
    expect(w.text()).toContain(`Pegawai terpilih: ${LABEL}`)
  })

  it('pilih → ketik 1 huruf: pilihan dilepas, input yang sama tetap fokus dan nilainya tetap; pencarian berjalan lagi', async () => {
    const { w, nip } = pasangInduk()
    const input = await pilihBudi(w)
    expect(nip.value).toBe('000000000000000001')
    expect((input.element as HTMLInputElement).value).toBe(LABEL)
    const el = input.element as HTMLInputElement
    el.focus()

    await input.setValue(`${LABEL}x`)
    await flushPromises()
    expect(nip.value).toBe('')
    expect(w.get('[data-testid="pegawai-picker"] input').element).toBe(el)
    expect(document.activeElement).toBe(el)
    expect(el.value).toBe(`${LABEL}x`)
    await vi.advanceTimersByTimeAsync(301)
    expect(list).toHaveBeenCalledTimes(2)
  })

  it('induk mengosongkan nip dari luar → kotak cari ikut kosong', async () => {
    const { w, nip } = pasangInduk()
    const input = await pilihBudi(w)
    expect((input.element as HTMLInputElement).value).toBe(LABEL)
    nip.value = ''
    await flushPromises()
    expect((w.get('[data-testid="pegawai-picker"] input').element as HTMLInputElement).value).toBe('')
    expect(w.find('[data-testid="pegawai-picker-terpilih"]').exists()).toBe(false)
  })
})
