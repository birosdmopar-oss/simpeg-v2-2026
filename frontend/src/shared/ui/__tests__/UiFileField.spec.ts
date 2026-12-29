/**
 * UiFileField (CR-049 D-F6): pilih atau seret-lepas berkas; berkas lolos menampilkan pratinjau (gambar kecil untuk
 * gambar, nama + ukuran untuk lainnya); pesan tolak jenis/ukuran sama untuk kedua cara.
 */
import { enableAutoUnmount, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { terapkanBatasUnggah } from '@/shared/batasUnggah'
import UiFileField from '../UiFileField.vue'

afterEach(() => {
  terapkanBatasUnggah()
  document.body.innerHTML = ''
})
enableAutoUnmount(afterEach)

beforeEach(() => {
  Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:pratinjau'), revokeObjectURL: vi.fn() })
})

const pasang = () => mount(UiFileField, { props: { label: 'Berkas SK', allowed: ['pdf', 'png'], maxMb: 1 }, attachTo: document.body })

async function lepas(wrapper: ReturnType<typeof pasang>, file: File): Promise<void> {
  const zona = wrapper.get('[data-testid="file-dropzone"]')
  await zona.trigger('dragenter', { dataTransfer: { files: [file] } })
  await zona.trigger('drop', { dataTransfer: { files: [file] } })
}

describe('UiFileField', () => {
  it('mengikuti perubahan batas Web Config saat kolom terbuka', async () => {
    const w = mount(UiFileField, { props: { label: 'Arsip', allowed: ['pdf'] } })
    terapkanBatasUnggah(3)
    await lepas(w, new File([new Uint8Array(3 * 1024 * 1024 + 1)], 'arsip.pdf'))
    expect(w.get('[role="alert"]').text()).toBe('Ukuran berkas melebihi 3 MB.')
  })

  it('seret-lepas gambar → change + pratinjau gambar; PDF → nama & ukuran', async () => {
    const w = pasang()
    const png = new File(['x'], 'foto.png', { type: 'image/png' })
    await lepas(w, png)
    expect(w.emitted('change')?.[0]).toEqual([png])
    expect(w.get('[data-testid="file-preview"] img').attributes('src')).toBe('blob:pratinjau')

    const pdf = new File([new Uint8Array(2048)], 'sk.pdf', { type: 'application/pdf' })
    await lepas(w, pdf)
    expect(w.get('[data-testid="file-preview"]').text()).toContain('sk.pdf')
    expect(w.get('[data-testid="file-preview"]').text()).toContain('2,0 KB')
    expect(w.find('[data-testid="file-preview"] img').exists()).toBe(false)
    expect(URL.revokeObjectURL).toHaveBeenCalledWith('blob:pratinjau')
  })

  it('pesan tolak jenis/ukuran tetap sama saat diseret', async () => {
    const w = pasang()
    await lepas(w, new File(['x'], 'virus.exe'))
    expect(w.get('[role="alert"]').text()).toBe('Jenis berkas .exe tidak diperbolehkan.')
    await lepas(w, new File([new Uint8Array(1024 * 1024 + 1)], 'besar.pdf'))
    expect(w.get('[role="alert"]').text()).toBe('Ukuran berkas melebihi 1 MB.')
    expect(w.emitted('change')?.at(-1)).toEqual([null])
    expect(w.find('[data-testid="file-preview"]').exists()).toBe(false)
  })

  it('CR-055 Q4R2-I2: nama tanpa ekstensi → pesan jelas (bukan ".sk tidak diperbolehkan" / ".?")', async () => {
    const w = pasang()
    await lepas(w, new File(['x'], 'sk'))
    expect(w.get('[role="alert"]').text()).toBe('Nama berkas tidak memiliki ekstensi. Gunakan berkas berekstensi .pdf, .png.')
    await lepas(w, new File(['x'], 'sk.'))
    expect(w.get('[role="alert"]').text()).toBe('Nama berkas tidak memiliki ekstensi. Gunakan berkas berekstensi .pdf, .png.')
    expect(w.emitted('change')?.at(-1)).toEqual([null])
  })
})

describe('UiFileField appearance="tombol" (CR-281, Figma Fase 5 C-02)', () => {
  const pasangTombol = (props: Record<string, unknown> = {}) =>
    mount(UiFileField, { props: { label: 'Berkas data gaji', allowed: ['xlsx', 'xls'], maxMb: 5, appearance: 'tombol', ...props }, attachTo: document.body })

  it('segmen "Pilih File" di kiri dan teks "Belum ada file dipilih" di kanan; tampilan bawaan tidak ikut dirender', () => {
    const w = pasangTombol()
    const kotak = w.get('[data-ui="file-tombol"]')
    const anak = Array.from(kotak.element.children).map((el) => el.getAttribute('data-ui'))
    expect(anak).toEqual(['file-pilih', 'file-nama'])
    expect(kotak.get('[data-ui="file-pilih"]').text()).toBe('Pilih File')
    expect(kotak.get('[data-ui="file-pilih"]').attributes('aria-hidden')).toBe('true')
    expect(kotak.get('[data-ui="file-nama"]').text()).toBe('Belum ada file dipilih')
    expect(w.get('[data-testid="file-dropzone"]').attributes('data-appearance')).toBe('tombol')
    expect(w.text()).not.toContain('Unggah berkas atau seret berkas ke sini')
  })

  it('tanpa prop: tampilan bawaan tetap (teks lama, tanpa segmen Pilih File)', () => {
    const w = pasang()
    expect(w.find('[data-ui="file-tombol"]').exists()).toBe(false)
    expect(w.text()).toContain('Unggah berkas atau seret berkas ke sini')
  })

  it('aksesibilitas: input file asli berlabel lewat for/id, menutupi kotak (bisa difokus dan dibuka dengan keyboard), aria-describedby ke petunjuk', () => {
    const w = pasangTombol()
    const input = w.get('input[type="file"]')
    expect(w.get('label').attributes('for')).toBe(input.attributes('id'))
    expect(w.get('label').text()).toBe('Berkas data gaji')
    expect(input.classes()).toEqual(expect.arrayContaining(['absolute', 'inset-0', 'opacity-0']))
    expect(input.attributes('tabindex')).toBeUndefined()
    expect(input.attributes('accept')).toBe('.xlsx,.xls')
    // R1: teks nama berkas ("Belum ada file dipilih") dibacakan lebih dulu, lalu petunjuk jenis/ukuran.
    const idDijelaskan = (input.attributes('aria-describedby') ?? '').split(' ')
    expect(idDijelaskan).toHaveLength(2)
    expect(w.get(`[id="${idDijelaskan[0]}"]`).text()).toBe('Belum ada file dipilih')
    expect(w.get(`[id="${idDijelaskan[1]}"]`).text()).toContain('Jenis berkas yang diperbolehkan')
    // Mode bawaan tidak berubah: hanya petunjuk.
    const bawaan = pasang()
    const idBawaan = (bawaan.get('input[type="file"]').attributes('aria-describedby') ?? '').split(' ')
    expect(idBawaan).toHaveLength(1)
    expect(bawaan.get(`[id="${idBawaan[0]}"]`).text()).toContain('Jenis berkas yang diperbolehkan')
    ;(input.element as HTMLInputElement).focus()
    expect(document.activeElement).toBe(input.element)
  })

  it('berkas lolos (seret-lepas) → nama tampil sekali di kotak, tanpa kartu pratinjau (Figma 2823:133963); emit sama seperti bawaan', async () => {
    const w = pasangTombol()
    const file = new File(['x'], 'gaji-desember.xlsx')
    await lepas(w, file)
    expect(w.get('[data-ui="file-nama"]').text()).toBe('gaji-desember.xlsx')
    expect(w.find('[data-testid="file-preview"]').exists()).toBe(false)
    expect(w.text().split('gaji-desember.xlsx')).toHaveLength(2)
    // Mode bawaan tetap menampilkan kartu pratinjau.
    const bawaan = pasang()
    await lepas(bawaan, new File(['x'], 'sk.pdf'))
    expect(bawaan.find('[data-testid="file-preview"]').exists()).toBe(true)
    expect(w.emitted('change')?.at(-1)).toEqual([file])
  })

  it('jenis berkas ditolak → garis merah, pesan role="alert" tertaut ke input, emit null', async () => {
    const w = pasangTombol()
    await lepas(w, new File(['x'], 'gaji.pdf'))
    const input = w.get('input[type="file"]')
    expect(w.get('[data-ui="file-tombol"]').classes()).toContain('border-danger')
    expect(input.attributes('aria-invalid')).toBe('true')
    const galat = w.get('[role="alert"]')
    expect(input.attributes('aria-describedby')).toContain(galat.attributes('id'))
    expect(w.get('[data-ui="file-nama"]').text()).toBe('Belum ada file dipilih')
    expect(w.emitted('change')?.at(-1)).toEqual([null])
  })

  it('disabled → input nonaktif', () => {
    const w = pasangTombol({ disabled: true })
    expect(w.get('input[type="file"]').attributes('disabled')).toBeDefined()
  })
})
