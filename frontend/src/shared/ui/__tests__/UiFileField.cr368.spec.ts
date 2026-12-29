/** CR-368: `appearance="pil"` (tombol "Lampirkan") dan `labelHidden`; validasi dan hapus berkas sama dengan tampilan lain. */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiFileField from '../UiFileField.vue'

async function pilih(w: ReturnType<typeof mount>, nama: string) {
  const el = w.get('input[type="file"]').element as HTMLInputElement
  Object.defineProperty(el, 'files', { configurable: true, value: [new File(['x'], nama)] })
  await w.get('input[type="file"]').trigger('change')
}

describe('UiFileField pil (CR-368)', () => {
  it('label hanya untuk pembaca layar; berkas terpilih tampil, ikut aria-describedby, dan bisa dihapus', async () => {
    const w = mount(UiFileField, { props: { label: 'Lampiran', allowed: ['pdf'], appearance: 'pil' } })
    expect(w.get('label').classes()).toContain('sr-only')
    expect(w.get('[data-ui="file-pil"]').text()).toBe('Lampirkan')
    await pilih(w, 'surat.pdf')
    const nama = w.get('[data-ui="file-nama"]')
    expect(nama.text()).toBe('surat.pdf')
    expect(w.get('input[type="file"]').attributes('aria-describedby')).toContain(nama.attributes('id'))
    await w.get('[data-testid="file-hapus"]').trigger('click')
    expect(w.find('[data-ui="file-nama"]').exists()).toBe(false)
    expect(w.emitted('change')!.at(-1)).toEqual([null])
  })

  it('jenis berkas salah → galat, tidak dipilih', async () => {
    const w = mount(UiFileField, { props: { label: 'Lampiran', allowed: ['pdf'], appearance: 'pil' } })
    await pilih(w, 'virus.exe')
    expect(w.find('[role="alert"]').exists()).toBe(true)
    expect(w.find('[data-ui="file-nama"]').exists()).toBe(false)
  })

  it('labelHidden → label sr-only pada tampilan lain; bawaan tetap terlihat', () => {
    const buat = (labelHidden: boolean) => mount(UiFileField, { props: { label: 'L', allowed: ['pdf'], appearance: 'tombol', labelHidden } })
    expect(buat(true).get('label').classes()).toContain('sr-only')
    expect(buat(false).get('label').classes()).not.toContain('sr-only')
  })
})
