/**
 * G-09 Web Config (DBV-006/CR-030) — halaman admin: daftar per kelompok + badge Bawaan/Tidak valid/Tidak dikenal, menu ⋮
 * (Edit → Hapus danger; Hapus hanya bila ada nilai tersimpan, Edit tidak ada untuk key tak dikenal; AGENTS.md bagian 1),
 * form ubah dengan validasi tipe + 422 backend, hapus lewat ConfirmDialog, dan route /web-config hanya role 1.
 */
import { flushPromises, mount } from '@vue/test-utils'
import { AxiosError } from 'axios'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('../services/webConfig.service', () => ({
  webConfigService: { list: vi.fn(), get: vi.fn(), save: vi.fn(), remove: vi.fn() },
}))

vi.mock('../services/master.service', () => ({ masterService: { options: vi.fn() } }))

import { Role } from '@/features/auth/types'
import router from '@/router'
import { rowMenuActions, selectRowAction } from '@/shared/components/__tests__/rowActionsMenu.helpers'
import { useToast } from '@/shared/ui'

import { masterService } from '../services/master.service'
import { webConfigService } from '../services/webConfig.service'
import WebConfigView from '../views/WebConfigView.vue'
import type { WebConfigItem } from '../webConfig.types'

function item(override: Partial<WebConfigItem>): WebConfigItem {
  return {
    config_name: 'x',
    id_web_config: null,
    config_value: null,
    remark: null,
    updated_at: null,
    updated_by: null,
    is_default: true,
    known: true,
    label: 'X',
    group: 'Identitas Instansi',
    type: 'text',
    description: 'Deskripsi.',
    default: '',
    effective: '',
    valid: true,
    personal: false,
    constraints: { max_length: 255 },
    ...override,
  }
}

const items: WebConfigItem[] = [
  item({ config_name: 'nama_kementerian', label: 'Nama Kementerian', id_web_config: 1, config_value: 'Kementerian Uji', effective: 'Kementerian Uji', is_default: false }),
  item({ config_name: 'TL1/PSW1', label: 'TL1 / PSW1', group: 'Potongan Tunjangan Kinerja (%)', type: 'decimal', default: null, effective: null, constraints: { min: 0, max: 100, scale: 2 } }),
  item({ config_name: 'TK', label: 'TK', group: 'Potongan Tunjangan Kinerja (%)', type: 'decimal', id_web_config: 3, config_value: '3,5', is_default: false, valid: false, default: null, effective: null, constraints: { min: 0, max: 100, scale: 2 } }),
  item({ config_name: 'key_lama', label: 'key_lama', group: 'Key Tidak Dikenal', type: null, known: false, id_web_config: 9, config_value: 'x', effective: 'x', is_default: false, valid: false, constraints: {} }),
]

async function mountView() {
  setActivePinia(createPinia())
  const wrapper = mount(WebConfigView, { attachTo: document.body })
  await flushPromises()
  return wrapper
}

function dialogButton(label: string, role = 'dialog'): HTMLButtonElement {
  const button = Array.from(document.body.querySelectorAll<HTMLButtonElement>(`[role="${role}"] button`)).find((b) => b.textContent?.trim() === label)
  if (!button) throw new Error(`tombol ${label} tidak ditemukan`)
  return button
}

beforeEach(() => {
  document.body.innerHTML = ''
  useToast().clear()
  vi.mocked(webConfigService.list).mockReset().mockResolvedValue(items)
  vi.mocked(webConfigService.save).mockReset()
  vi.mocked(webConfigService.remove).mockReset()
})

describe('WebConfigView', () => {
  it('daftar per kelompok, nilai berlaku, dan badge', async () => {
    const wrapper = await mountView()

    const groups = wrapper.findAll('th[scope="colgroup"]').map((th) => th.text())
    expect(groups).toEqual(['Identitas Instansi', 'Potongan Tunjangan Kinerja (%)', 'Key Tidak Dikenal'])

    const nama = wrapper.get('[data-testid="web-config-row-nama_kementerian"]')
    expect(nama.text()).toContain('Kementerian Uji')
    expect(nama.find('[data-badge]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="web-config-row-TL1-PSW1"]').get('[data-badge]').attributes('data-badge')).toBe('default')
    expect(wrapper.get('[data-testid="web-config-row-TK"]').get('[data-badge]').attributes('data-badge')).toBe('invalid')
    expect(wrapper.get('[data-testid="web-config-row-key_lama"]').get('[data-badge]').attributes('data-badge')).toBe('unknown')

    await wrapper.get('[data-testid="web-config-search"]').setValue('psw')
    expect(wrapper.findAll('tr[data-testid^="web-config-row-"]').map((r) => r.attributes('data-testid'))).toEqual(['web-config-row-TL1-PSW1'])
    wrapper.unmount()
  })

  it('menu ⋮: Edit lalu Hapus (danger) hanya bila ada nilai tersimpan; key tak dikenal hanya Hapus', async () => {
    const wrapper = await mountView()

    expect(await rowMenuActions(wrapper, 'web-config-actions-nama_kementerian')).toEqual([
      { key: 'edit', label: 'Edit', disabled: false, danger: false },
      { key: 'delete', label: 'Hapus', disabled: false, danger: true },
    ])
    expect((await rowMenuActions(wrapper, 'web-config-actions-TL1-PSW1')).map((a) => a.key)).toEqual(['edit'])
    expect((await rowMenuActions(wrapper, 'web-config-actions-key_lama')).map((a) => a.key)).toEqual(['delete'])
    expect(wrapper.get('[data-testid="web-config-actions-TK"]').attributes('aria-label')).toBe('Aksi untuk TK')
    wrapper.unmount()
  })

  it('CR-365: key id_ref dipilih lewat nama; ID tersimpan yang tidak aktif ditandai', async () => {
    vi.mocked(webConfigService.list).mockResolvedValue([
      item({ config_name: 'id_unit_kepegawaian', label: 'Unit Kepegawaian', id_web_config: 5, config_value: '99', effective: '99', is_default: false, type: 'id_ref', constraints: { ref: 'unit' } }),
    ])
    vi.mocked(masterService.options).mockResolvedValue([{ id: '8', nama: 'Sekretariat', parent: null }])
    const wrapper = await mountView()
    await selectRowAction(wrapper, 'web-config-actions-id_unit_kepegawaian', 'edit')
    await flushPromises()
    expect(masterService.options).toHaveBeenCalledWith('unit')
    const pilihan = [...document.body.querySelectorAll('[role="dialog"] select option')].map((o) => o.textContent?.trim())
    expect(pilihan).toContain('Sekretariat (8)')
    expect(pilihan).toContain('ID 99 — tidak aktif atau tidak ditemukan')
    wrapper.unmount()
  })

  it('Edit: validasi tipe di form, lalu simpan; 422 backend dipetakan ke field', async () => {
    const wrapper = await mountView()
    await selectRowAction(wrapper, 'web-config-actions-TL1-PSW1', 'edit')

    const input = document.body.querySelector<HTMLInputElement>('input[name="config_value"]')
    if (!input) throw new Error('input nilai tidak ada')
    // CR-199 (V5): pola UiFormDialog inline — satu kolom, label kiri; Simpan di footer dialog lewat atribut form.
    const form = document.body.querySelector<HTMLFormElement>('form[data-testid="web-config-form"]')!
    expect(form.classList).not.toContain('md:grid-cols-2')
    expect(input.closest('[data-layout="inline"]')).not.toBeNull()
    const simpan = document.body.querySelector<HTMLButtonElement>('[data-testid="web-config-form-submit"]')!
    expect(form.contains(simpan)).toBe(false)
    expect(simpan.getAttribute('form')).toBe(form.id)
    input.value = '1,5'
    input.dispatchEvent(new Event('input'))
    dialogButton('Simpan').click()
    await flushPromises()
    expect(document.body.textContent).toContain('Gunakan titik sebagai pemisah desimal')
    expect(webConfigService.save).not.toHaveBeenCalled()

    vi.mocked(webConfigService.save).mockRejectedValueOnce({
      status: 422,
      message: 'Nilai harus antara 0 dan 100.',
      errors: { config_value: ['Nilai harus antara 0 dan 100.'] },
      isNetworkError: false,
      original: new AxiosError('x'),
    })
    input.value = '50'
    input.dispatchEvent(new Event('input'))
    dialogButton('Simpan').click()
    await flushPromises()
    expect(webConfigService.save).toHaveBeenCalledWith('TL1/PSW1', { config_value: '50', remark: '' })
    expect(document.body.textContent).toContain('Nilai harus antara 0 dan 100.')

    vi.mocked(webConfigService.save).mockResolvedValueOnce({ ...items[1]!, config_value: '0.5', effective: '0.5', is_default: false })
    input.value = '0.5'
    input.dispatchEvent(new Event('input'))
    dialogButton('Simpan').click()
    await flushPromises()
    expect(webConfigService.save).toHaveBeenLastCalledWith('TL1/PSW1', { config_value: '0.5', remark: '' })
    expect(useToast().items.value.map((t) => t.message)).toContain('"TL1 / PSW1" disimpan.')
    expect(webConfigService.list).toHaveBeenCalledTimes(2)
    wrapper.unmount()
  })

  it('Fase 5A F5-16: date_range_list diisi lewat textarea, format salah ditolak, nilai sah disimpan', async () => {
    const rentang = item({
      config_name: 'rentang_puasa', label: 'Rentang Puasa', group: 'Jam Kerja & Puasa', type: 'date_range_list', constraints: {},
    })
    vi.mocked(webConfigService.list).mockResolvedValue([...items, rentang])
    const wrapper = await mountView()
    await selectRowAction(wrapper, 'web-config-actions-rentang_puasa', 'edit')

    const textarea = document.body.querySelector<HTMLTextAreaElement>('textarea[name="config_value"]')
    if (!textarea) throw new Error('textarea nilai tidak ada')
    expect(document.body.textContent).toContain('Tipe: Rentang tanggal.')

    textarea.value = '2026-02-18 - 2026-03-19'
    textarea.dispatchEvent(new Event('input'))
    dialogButton('Simpan').click()
    await flushPromises()
    expect(document.body.textContent).toContain('Baris 1: format harus YYYY-MM-DD..YYYY-MM-DD')
    expect(webConfigService.save).not.toHaveBeenCalled()

    vi.mocked(webConfigService.save).mockResolvedValueOnce({ ...rentang, config_value: '2026-02-18..2026-03-19', is_default: false })
    textarea.value = '2026-02-18..2026-03-19'
    textarea.dispatchEvent(new Event('input'))
    dialogButton('Simpan').click()
    await flushPromises()
    expect(webConfigService.save).toHaveBeenCalledWith('rentang_puasa', { config_value: '2026-02-18..2026-03-19', remark: '' })
    expect(useToast().items.value.map((t) => t.message)).toContain('"Rentang Puasa" disimpan.')
    wrapper.unmount()
  })

  it('Hapus lewat ConfirmDialog → nilai kembali ke bawaan', async () => {
    vi.mocked(webConfigService.remove).mockResolvedValue({ deleted: true, item: { ...items[0]!, is_default: true } })
    const wrapper = await mountView()

    await selectRowAction(wrapper, 'web-config-actions-nama_kementerian', 'delete')
    const dialog = document.body.querySelector('[role="alertdialog"]')
    expect(dialog?.textContent).toContain('Hapus nilai "Nama Kementerian"?')
    expect(dialog?.textContent).toContain('kembali memakai nilai bawaan')
    expect(webConfigService.remove).not.toHaveBeenCalled()

    dialogButton('Hapus', 'alertdialog').click()
    await flushPromises()
    expect(webConfigService.remove).toHaveBeenCalledWith('nama_kementerian')
    expect(useToast().items.value.map((t) => t.message)).toContain('"Nama Kementerian" kembali ke nilai bawaan.')
    wrapper.unmount()
  })

  it('route /web-config hanya untuk role 1', () => {
    const route = router.getRoutes().find((r) => r.name === 'web-config')
    expect(route?.path).toBe('/web-config')
    expect(route?.meta.roles).toEqual([Role.SUPER_ADMIN])
  })
})

describe('WebConfigView — kolom Aksi sticky di layar sempit (ISSUE-029 / CR-053)', () => {
  /** Ukuran area gulir tabel (jsdom tidak menghitung tata letak). */
  function setScrollSize(el: HTMLElement, size: { scrollWidth: number; clientWidth: number; scrollLeft: number }): void {
    Object.defineProperty(el, 'scrollWidth', { configurable: true, value: size.scrollWidth })
    Object.defineProperty(el, 'clientWidth', { configurable: true, value: size.clientWidth })
    Object.defineProperty(el, 'scrollLeft', { configurable: true, writable: true, value: size.scrollLeft })
  }

  it('header "Aksi" dan sel ⋮ menempel di kanan berlatar sama dengan baris', async () => {
    const wrapper = await mountView()

    const header = wrapper.get('[data-testid="web-config-col-actions"]')
    expect(header.text()).toBe('Aksi')
    expect(header.classes()).toEqual(expect.arrayContaining(['sticky', 'right-0', 'bg-slate-50', 'whitespace-nowrap']))

    for (const name of ['nama_kementerian', 'TL1-PSW1', 'TK', 'key_lama']) {
      const cell = wrapper.get(`[data-testid="web-config-actions-${name}"]`).element.closest('td') as HTMLElement
      expect([...cell.classList]).toEqual(expect.arrayContaining(['sticky', 'right-0', 'bg-white', 'group-hover:bg-slate-50']))
      expect(cell.closest('tr')?.classList.contains('group')).toBe(true)
    }
    wrapper.unmount()
  })

  it('CR-058: label baris judul grup menempel di kiri saat tabel digeser (390 px)', async () => {
    const wrapper = await mountView()

    const labels = wrapper.findAll('[data-testid^="web-config-group-"]')
    expect(labels.length).toBeGreaterThan(0)
    for (const label of labels) {
      expect(label.classes()).toEqual(expect.arrayContaining(['sticky', 'left-0', 'whitespace-nowrap']))
      const th = label.element.closest('th') as HTMLElement
      expect(th.getAttribute('colspan')).toBe('5')
      expect(th.getAttribute('scope')).toBe('colgroup')
      expect(label.text()).toBe(label.attributes('data-testid')!.replace('web-config-group-', ''))
    }
    wrapper.unmount()
  })

  it('bayangan pemisah hanya selama masih ada kolom tergulir di bawah kolom Aksi (600 dan 390 px)', async () => {
    const wrapper = await mountView()
    const scroller = wrapper.get('[data-testid="web-config-table-scroll"]')
    const header = () => wrapper.get('[data-testid="web-config-col-actions"]')
    const cell = () => wrapper.get('[data-testid="web-config-actions-TK"]').element.closest('td') as HTMLElement
    expect(header().classes()).not.toContain('shadow-sticky-end')

    for (const width of [600, 390]) {
      // Tabel 900px di area sempit, belum digeser → ada isi di bawah kolom Aksi.
      setScrollSize(scroller.element as HTMLElement, { scrollWidth: 900, clientWidth: width, scrollLeft: 0 })
      await scroller.trigger('scroll')
      expect(header().classes()).toContain('shadow-sticky-end')
      expect(cell().classList.contains('shadow-sticky-end')).toBe(true)

      // Digeser sampai ujung kanan → tidak ada yang tertutup lagi.
      setScrollSize(scroller.element as HTMLElement, { scrollWidth: 900, clientWidth: width, scrollLeft: 900 - width })
      await scroller.trigger('scroll')
      expect(header().classes()).not.toContain('shadow-sticky-end')
      expect(cell().classList.contains('shadow-sticky-end')).toBe(false)
    }

    // Layar lebar setelah resize jendela: tabel muat → tanpa bayangan.
    setScrollSize(scroller.element as HTMLElement, { scrollWidth: 900, clientWidth: 900, scrollLeft: 0 })
    window.dispatchEvent(new Event('resize'))
    await flushPromises()
    expect(header().classes()).not.toContain('shadow-sticky-end')
    wrapper.unmount()
  })
})

describe('WebConfigView — kosong tidak tampil sebelum data dimuat (CR-267)', () => {
  it('selama daftar tertunda tidak ada teks kosong; sesudah respons kosong ada (CR-267)', async () => {
    let selesai!: (v: WebConfigItem[]) => void
    vi.mocked(webConfigService.list).mockReset().mockReturnValue(new Promise((r) => (selesai = r)))
    setActivePinia(createPinia())
    const w = mount(WebConfigView, { attachTo: document.body })
    expect(w.find('[data-testid="web-config-empty"]').exists()).toBe(false)
    await flushPromises()
    expect(w.find('[data-testid="web-config-empty"]').exists()).toBe(false)
    selesai([])
    await flushPromises()
    expect(w.find('[data-testid="web-config-empty"]').exists()).toBe(true)
    w.unmount()
  })

  it('galat muat tidak menampilkan teks kosong (CR-267)', async () => {
    vi.mocked(webConfigService.list).mockReset().mockRejectedValue(new Error('x'))
    setActivePinia(createPinia())
    const w = mount(WebConfigView, { attachTo: document.body })
    await flushPromises()
    expect(w.find('[data-testid="web-config-empty"]').exists()).toBe(false)
    w.unmount()
  })
})
