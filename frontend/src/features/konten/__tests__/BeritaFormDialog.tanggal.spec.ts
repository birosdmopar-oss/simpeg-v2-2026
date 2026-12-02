/**
 * CR-212 R1 (putusan Horii 02-12): Tanggal Terbit tidak sah (31/02) di form Tambah Berita — teks ketikan TETAP tampil,
 * galat inline langsung tampil (dan tetap terlihat sesudah Simpan, tidak ditimpa "wajib diisi"), model tidak berisi
 * tanggal salah, sehingga form tidak bisa disimpan.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

const create = vi.fn()
vi.mock('../services/kelolaTeks.service', () => ({
  beritaKelolaService: { create: (...a: unknown[]) => create(...a), update: vi.fn(), detail: vi.fn() },
}))

import BeritaFormDialog from '../components/BeritaFormDialog.vue'

afterEach(() => {
  document.body.innerHTML = ''
  create.mockReset()
})
enableAutoUnmount(afterEach)

const q = <E extends Element = HTMLElement>(sel: string) => document.body.querySelector<E>(sel)

/** Seperti browser: `beforeinput` (ditangani UiDatePicker per segmen) lalu, bila tidak dibatalkan, perubahan bawaan + `input`. */
async function ketikHuruf(el: HTMLInputElement, teks: string): Promise<void> {
  for (const ch of teks) {
    const ev = new InputEvent('beforeinput', { data: ch, inputType: 'insertText', bubbles: true, cancelable: true })
    el.dispatchEvent(ev)
    if (!ev.defaultPrevented) {
      const pos = el.selectionStart ?? el.value.length
      el.setRangeText(ch, pos, el.selectionEnd ?? pos, 'end')
      el.dispatchEvent(new InputEvent('input', { data: ch, inputType: 'insertText', bubbles: true }))
    }
    await flushPromises()
  }
}

async function pasang() {
  mount(BeritaFormDialog, {
    props: { open: true, row: null, opsiKategori: [{ value: '1', label: 'Umum' }], opsiUnitSatker: [] },
    attachTo: document.body,
  })
  await flushPromises()
  const tanggal = q<HTMLInputElement>('input[name="publish_at"]') as HTMLInputElement
  const galat = () => tanggal.closest('div[class]')?.parentElement?.parentElement?.querySelector('[role="alert"]')?.textContent?.trim() ?? ''
  return { tanggal, galat }
}

describe('BeritaFormDialog — Tanggal Terbit tidak sah (CR-212 R1)', () => {
  it('ketik 31/02/2026: teks tetap, galat langsung, Simpan tidak memanggil API dan galat format tetap terlihat', async () => {
    const { tanggal, galat } = await pasang()
    tanggal.focus()
    await ketikHuruf(tanggal, '31022026')
    expect(tanggal.value).toBe('31/02/2026')
    expect(tanggal.getAttribute('aria-invalid')).toBe('true')
    expect(galat()).toContain('Format tanggal tidak valid')

    tanggal.dispatchEvent(new Event('blur'))
    await flushPromises()
    expect(tanggal.value).toBe('31/02/2026')

    q<HTMLFormElement>('form')?.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(create).not.toHaveBeenCalled()
    expect(tanggal.value).toBe('31/02/2026')
    expect(galat()).toContain('Format tanggal tidak valid')
    expect(galat()).not.toContain('wajib diisi')
  })

  it('sah lalu diubah jadi 31/02: nilai sah lama tidak ikut terkirim; diperbaiki ke 28/02 → galat hilang', async () => {
    const { tanggal, galat } = await pasang()
    tanggal.focus()
    await ketikHuruf(tanggal, '23122026')
    expect(galat()).toBe('')
    tanggal.setSelectionRange(0, 10)
    await ketikHuruf(tanggal, '31022026')
    expect(tanggal.value).toBe('31/02/2026')
    q<HTMLFormElement>('form')?.dispatchEvent(new Event('submit', { cancelable: true }))
    await flushPromises()
    expect(create).not.toHaveBeenCalled()

    tanggal.setSelectionRange(0, 10)
    await ketikHuruf(tanggal, '28022026')
    expect(tanggal.value).toBe('28/02/2026')
    expect(galat()).not.toContain('Format tanggal tidak valid')
  })
})
