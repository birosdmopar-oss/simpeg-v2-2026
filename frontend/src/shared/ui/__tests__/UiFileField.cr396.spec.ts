/** CR-396 (U-37, G-049): galat berkas dari form menandai kotak unggah, pratinjau rusak memakai ikon aplikasi, dan pilihan nonaktif tetap bisa merah. */
import { mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import UiFileField from '../UiFileField.vue'
import UiSelect from '../UiSelect.vue'

async function pilih(w: ReturnType<typeof mount>, nama: string, type = '') {
  const input = w.get('input[type="file"]')
  Object.defineProperty(input.element, 'files', { configurable: true, value: [new File(['x'], nama, { type })] })
  await input.trigger('change')
}

beforeEach(() => {
  vi.stubGlobal('URL', Object.assign(URL, { createObjectURL: vi.fn(() => 'blob:uji'), revokeObjectURL: vi.fn() }))
})
afterEach(() => {
  vi.unstubAllGlobals()
})

describe('UiFileField — galat dari form (CR-396)', () => {
  it.each(['default', 'dropzone', 'tombol', 'pil'] as const)('%s: kotak merah, aria-invalid, dan satu pesan yang ditautkan', (appearance) => {
    const w = mount(UiFileField, { props: { label: 'Berkas', allowed: ['pdf'], appearance, error: 'Berkas wajib diunggah.', errorTestid: 'galat-uji' } })
    const input = w.get('input[type="file"]')
    const pesan = w.get('[data-testid="galat-uji"]')
    expect(w.findAll('[role="alert"]')).toHaveLength(1)
    expect(pesan.text()).toBe('Berkas wajib diunggah.')
    expect(input.attributes('aria-invalid')).toBe('true')
    expect(input.attributes('aria-describedby')).toContain(pesan.attributes('id'))
    expect(w.html()).toMatch(/class="[^"]*(?<![\w:-])border-danger(?![\w-])/)
  })

  it('dropzone: berkas yang sudah dipilih lalu ditolak server tetap tampil, kartunya merah', async () => {
    const w = mount(UiFileField, { props: { label: 'Berkas', allowed: ['pdf'], appearance: 'dropzone' } })
    await pilih(w, 'surat.pdf')
    await w.setProps({ error: 'Berkas ditolak.' })
    expect(w.text()).toContain('surat.pdf')
    expect(w.html()).toMatch(/class="[^"]*(?<![\w:-])border-danger(?![\w-])/)
  })

  it('galat jenis berkas dari komponen didahulukan, tidak tampil dua kali', async () => {
    const w = mount(UiFileField, { props: { label: 'Berkas', allowed: ['pdf'], error: 'Berkas wajib diunggah.' } })
    await pilih(w, 'virus.exe')
    expect(w.findAll('[role="alert"]')).toHaveLength(1)
    expect(w.get('[role="alert"]').text()).not.toContain('wajib diunggah')
  })

  it('invalid tanpa pesan: hanya tanda merah', () => {
    const w = mount(UiFileField, { props: { label: 'Berkas', allowed: ['pdf'], invalid: true } })
    expect(w.get('input[type="file"]').attributes('aria-invalid')).toBe('true')
    expect(w.find('[role="alert"]').exists()).toBe(false)
  })

  it('label berakhiran " *": bintang merah, teks label tetap', () => {
    const w = mount(UiFileField, { props: { label: 'Berkas *', allowed: ['pdf'] } })
    expect(w.get('label').text()).toBe('Berkas *')
    expect(w.get('label .text-danger-strong').text()).toBe('*')
  })

  it.each(['default', 'dropzone'] as const)('%s: gambar yang tidak bisa dibuka → ikon aplikasi, bukan <img> rusak', async (appearance) => {
    const w = mount(UiFileField, { props: { label: 'Foto', allowed: ['jpg'], appearance } })
    await pilih(w, 'rusak.jpg', 'image/jpeg')
    await w.get('img').trigger('error')
    expect(w.find('img').exists()).toBe(false)
    expect(w.find('[data-testid="file-gambar-rusak"]').exists()).toBe(true)
    expect(w.text()).toContain('rusak.jpg')
  })
})

it('UiSelect nonaktif yang wajib tetap berbingkai merah saat galat (G-049)', () => {
  const w = mount(UiSelect, { props: { modelValue: '', label: 'Jabatan', options: [], disabled: true, state: 'error', helpText: 'Wajib dipilih.' } })
  expect(w.html()).toMatch(/class="[^"]*(?<![\w:-])border-danger(?![\w-])/)
})
