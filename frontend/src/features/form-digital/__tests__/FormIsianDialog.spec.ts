/**
 * MAKE-083 — dialog isian form digital: tidak bisa ditutup (Esc ditahan, tanpa X), validasi wajib klien, payload jawaban
 * per tipe, 409 → selesai dengan pesan, 422 → galat di bawah pertanyaan, label dirender sebagai teks (bukan HTML).
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { AxiosError } from 'axios'
import { afterEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/formDigital.service', () => ({ formDigitalService: { isi: vi.fn() } }))

import FormIsianDialog from '../components/FormIsianDialog.vue'
import { formDigitalService } from '../services/formDigital.service'
import type { FormSaya } from '../types'

const svc = vi.mocked(formDigitalService)
const apiError = (status: number, message: string, errors: Record<string, string[]> | null = null) => ({ status, message, errors, isNetworkError: false, original: new AxiosError(message) })
const q = <T extends Element = HTMLElement>(sel: string) => document.body.querySelector<T>(sel)

const form: FormSaya = {
  id: 7,
  judul_form: 'Survei Kepuasan',
  keterangan: null,
  tgl_mulai: '2026-11-01',
  tgl_akhir: '2026-11-30',
  form: {
    versi: 1,
    pertanyaan: [
      { id: 'nama', tipe: 'teks', label: '<b>Nama</b>', wajib: true, maks: 255 },
      { id: 'minat', tipe: 'pilihan_ganda', label: 'Minat', wajib: false, opsi: ['A', 'B'] },
      { id: 'umur', tipe: 'angka', label: 'Umur', wajib: false },
      { id: 'saran', tipe: 'paragraf', label: 'Saran', wajib: false, maks: 5000 },
    ],
  },
}

function isiTeks(sel: string, nilai: string): void {
  const el = q<HTMLInputElement>(sel)!
  el.value = nilai
  el.dispatchEvent(new Event('input'))
}

afterEach(() => {
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

describe('FormIsianDialog', () => {
  it('tidak bisa ditutup: tanpa tombol Tutup, Esc tidak menutup', async () => {
    mount(FormIsianDialog, { props: { form }, attachTo: document.body })
    await flushPromises()

    expect(q('[data-testid="form-isian-dialog"]')).not.toBeNull()
    expect(q('[aria-label="Tutup"]')).toBeNull()
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()
    expect(q('[data-testid="form-isian-dialog"]')).not.toBeNull()
  })

  it('paragraf dirender sebagai textarea', async () => {
    mount(FormIsianDialog, { props: { form }, attachTo: document.body })
    await flushPromises()
    expect(q('[data-testid="form-isian-q-saran"] textarea')).not.toBeNull()
  })

  it('label HTML dirender sebagai teks', async () => {
    mount(FormIsianDialog, { props: { form }, attachTo: document.body })
    await flushPromises()

    expect(q('[data-testid="form-isian-q-nama"]')!.innerHTML).toContain('&lt;b&gt;Nama&lt;/b&gt;')
    expect(q('[data-testid="form-isian-q-nama"] b')).toBeNull()
  })

  it('wajib kosong → galat lokal tanpa request; terisi → payload per tipe lalu selesai', async () => {
    svc.isi.mockResolvedValue({ id: 1 })
    const w = mount(FormIsianDialog, { props: { form }, attachTo: document.body })
    await flushPromises()

    q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
    await flushPromises()
    expect(svc.isi).not.toHaveBeenCalled()
    expect(q('[data-testid="form-isian-q-nama"]')!.textContent).toContain('Wajib diisi.')

    isiTeks('[data-testid="form-isian-q-nama"] input', ' Budi ')
    isiTeks('[data-testid="form-isian-q-umur"] input', '30')
    q<HTMLElement>('[data-testid="form-isian-q-minat"] label')!.click()
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
    await flushPromises()

    expect(svc.isi).toHaveBeenCalledWith(7, { nama: 'Budi', minat: ['A'], umur: 30 }, {})
    expect(w.emitted('selesai')).toEqual([[null]])
  })

  it('409 → selesai dengan pesan sudah diisi', async () => {
    svc.isi.mockRejectedValue(apiError(409, 'Sudah diisi'))
    const w = mount(FormIsianDialog, { props: { form }, attachTo: document.body })
    await flushPromises()
    isiTeks('[data-testid="form-isian-q-nama"] input', 'Budi')
    q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
    await flushPromises()

    expect(w.emitted('selesai')).toEqual([['Form ini sudah pernah Anda isi.']])
  })

  it('CR-364: 404 (form dinonaktifkan saat dialog terbuka) → selesai dengan pesan, dialog tidak macet', async () => {
    svc.isi.mockRejectedValue(apiError(404, 'Form tidak ditemukan.'))
    const w = mount(FormIsianDialog, { props: { form }, attachTo: document.body })
    await flushPromises()
    isiTeks('[data-testid="form-isian-q-nama"] input', 'Budi')
    q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
    await flushPromises()
    expect(w.emitted('selesai')?.[0]?.[0]).toContain('sudah tidak tersedia')
  })

  it('422 → galat server di bawah pertanyaan, dialog tetap', async () => {
    svc.isi.mockRejectedValue(apiError(422, 'Jawaban tidak valid.', { 'jawaban.umur': ['Minimal 18.'] }))
    const w = mount(FormIsianDialog, { props: { form }, attachTo: document.body })
    await flushPromises()
    isiTeks('[data-testid="form-isian-q-nama"] input', 'Budi')
    q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
    await flushPromises()

    expect(w.emitted('selesai')).toBeUndefined()
    expect(q('[data-testid="form-isian-q-umur"]')!.textContent).toContain('Minimal 18.')
  })
})

describe('FormIsianDialog — tanggal tidak sah & batas karakter (CR-212 R3)', () => {
  const formTanggal = (wajib: boolean): FormSaya => ({
    ...form,
    form: { versi: 1, pertanyaan: [{ id: 'tgl', tipe: 'tanggal', label: 'Tanggal', wajib }, { id: 'nama', tipe: 'teks', label: 'Nama', wajib: false, maks: 5 }] },
  })

  async function ketikTanggal(teks: string): Promise<HTMLInputElement> {
    const el = q<HTMLInputElement>('#fi-tgl') ?? q<HTMLInputElement>('[data-testid="form-isian-q-tgl"] input')!
    el.focus()
    el.setSelectionRange(0, el.value.length)
    for (const ch of teks) {
      el.dispatchEvent(new InputEvent('beforeinput', { data: ch, inputType: 'insertText', bubbles: true, cancelable: true }))
      await flushPromises()
    }
    return el
  }

  it('tanggal OPSIONAL 31/02/2026 → galat tampil + aria-invalid; Simpan tidak terkirim; diperbaiki → terkirim', async () => {
    svc.isi.mockReset().mockResolvedValue({ id: 1 })
    mount(FormIsianDialog, { props: { form: formTanggal(false) }, attachTo: document.body })
    await flushPromises()
    const el = await ketikTanggal('31022026')
    expect(el.value).toBe('31/02/2026')
    const galat = q('[data-testid="form-isian-galat-tgl"]')!
    expect(galat.textContent).toContain('Format tanggal tidak valid')
    expect(galat.getAttribute('role')).toBe('alert')
    expect(el.getAttribute('aria-invalid')).toBe('true')
    expect(el.getAttribute('aria-describedby')).toBe(galat.id)

    q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
    await flushPromises()
    expect(svc.isi).not.toHaveBeenCalled()

    await ketikTanggal('28022026')
    expect(q('[data-testid="form-isian-galat-tgl"]')).toBeNull()
    q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
    await flushPromises()
    expect(svc.isi).toHaveBeenCalledWith(7, { tgl: '2026-02-28' }, {})
  })

  it('tanggal WAJIB 31/02 → Simpan menampilkan galat format, bukan "Wajib diisi."', async () => {
    svc.isi.mockReset()
    mount(FormIsianDialog, { props: { form: formTanggal(true) }, attachTo: document.body })
    await flushPromises()
    await ketikTanggal('31022026')
    q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
    await flushPromises()
    expect(svc.isi).not.toHaveBeenCalled()
    const teks = q('[data-testid="form-isian-galat-tgl"]')!.textContent
    expect(teks).toContain('Format tanggal tidak valid')
    expect(teks).not.toContain('Wajib diisi.')
  })

  it('Simpan = tombol submit milik form (atribut form) — penjaga submit berlaku', async () => {
    mount(FormIsianDialog, { props: { form: formTanggal(false) }, attachTo: document.body })
    await flushPromises()
    const tombol = q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!
    expect(tombol.type).toBe('submit')
    expect(tombol.form).toBe(q('form'))
  })

  it('teks ber-maks dibatasi keras code point (maks 5)', async () => {
    mount(FormIsianDialog, { props: { form: formTanggal(false) }, attachTo: document.body })
    await flushPromises()
    isiTeks('[data-testid="form-isian-q-nama"] input', '😀😀😀😀😀😀😀')
    await flushPromises()
    expect([...q<HTMLInputElement>('[data-testid="form-isian-q-nama"] input')!.value]).toHaveLength(5)
  })
})

describe('FormIsianDialog — Enter tidak mengirim kuesioner (CR-214)', () => {
  const formLengkap: FormSaya = {
    ...form,
    form: {
      versi: 1,
      pertanyaan: [
        { id: 'nama', tipe: 'teks', label: 'Nama', wajib: false, maks: 255 },
        { id: 'umur', tipe: 'angka', label: 'Umur', wajib: false },
        { id: 'tgl', tipe: 'tanggal', label: 'Tanggal', wajib: false },
        { id: 'saran', tipe: 'paragraf', label: 'Saran', wajib: false, maks: 5000 },
      ],
    },
  }
  const enter = (el: Element) => {
    const ev = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true })
    el.dispatchEvent(ev)
    return ev
  }

  it.each([
    ['teks', '[data-testid="form-isian-q-nama"] input'],
    ['angka', '[data-testid="form-isian-q-umur"] input'],
    ['tanggal', '#fi-tgl'],
  ])('Enter di kotak %s ditahan (pengiriman implisit dibatalkan) dan isi() tidak dipanggil', async (_n, sel) => {
    svc.isi.mockReset().mockResolvedValue({ id: 1 })
    mount(FormIsianDialog, { props: { form: formLengkap }, attachTo: document.body })
    await flushPromises()
    isiTeks('[data-testid="form-isian-q-nama"] input', 'Budi')
    const ev = enter(q(sel)!)
    await flushPromises()
    expect(ev.defaultPrevented).toBe(true)
    expect(svc.isi).not.toHaveBeenCalled()
  })

  it('Enter di textarea tidak ditahan (baris baru tetap bisa)', async () => {
    mount(FormIsianDialog, { props: { form: formLengkap }, attachTo: document.body })
    await flushPromises()
    const ta = q<HTMLTextAreaElement>('[data-testid="form-isian-q-saran"] textarea')!
    expect(enter(ta).defaultPrevented).toBe(false)
  })

  it('klik Simpan tetap mengirim', async () => {
    svc.isi.mockReset().mockResolvedValue({ id: 1 })
    mount(FormIsianDialog, { props: { form: formLengkap }, attachTo: document.body })
    await flushPromises()
    isiTeks('[data-testid="form-isian-q-nama"] input', 'Budi')
    await flushPromises()
    q<HTMLButtonElement>('[data-testid="form-isian-simpan"]')!.click()
    await flushPromises()
    expect(svc.isi).toHaveBeenCalledWith(7, { nama: 'Budi' }, {})
  })
})
