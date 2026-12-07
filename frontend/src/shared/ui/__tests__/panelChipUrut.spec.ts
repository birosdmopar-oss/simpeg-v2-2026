/**
 * CR-216 — komponen `shared/ui` baru untuk Daftar Pegawai V5: UiDrawer (panel samping), UiChip (chip yang bisa dihapus),
 * UiSortableTh (kepala kolom ber-urut). Menguji keyboard, ARIA, dan fokus (AGENTS.md §3.3), bukan hanya klik.
 */
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { defineComponent, ref } from 'vue'

import { UiChip, UiDrawer, UiSortableTh } from '..'

enableAutoUnmount(afterEach)

const esc = (el: Element | Document = document): void => {
  el.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', code: 'Escape', bubbles: true, cancelable: true }))
}
const jeda = (): Promise<void> => new Promise((r) => setTimeout(r, 0))

describe('UiDrawer', () => {
  const Pemakai = defineComponent({
    components: { UiDrawer },
    setup() {
      const open = ref(false)
      return { open }
    },
    template: `<div>
      <button type="button" data-testid="pemicu" @click="open = true">Filter</button>
      <UiDrawer v-model:open="open" title="Filter" description="Saring daftar." testid="panel">
        <template #tabs><div data-testid="isi-tab">tab</div></template>
        <input name="a" aria-label="Isian pertama" data-testid="isian-a" />
        <template #footer>
          <button type="button" data-testid="reset">Reset</button>
          <button type="button" data-testid="terapkan" @click="open = false">Terapkan</button>
        </template>
      </UiDrawer>
    </div>`,
  })

  it('role dialog berlabel judul + deskripsi; fokus masuk panel; tombol × berlabel "Tutup"; slot tabs dan footer', async () => {
    const w = mount(Pemakai, { attachTo: document.body })
    expect(document.querySelector('[role="dialog"]')).toBeNull()
    await w.get('[data-testid="pemicu"]').trigger('click')
    await flushPromises()
    const panel = document.querySelector('[role="dialog"]') as HTMLElement
    expect(panel).not.toBeNull()
    expect(panel.getAttribute('data-testid')).toBe('panel')
    expect(document.getElementById(panel.getAttribute('aria-labelledby')!)?.textContent).toBe('Filter')
    expect(document.getElementById(panel.getAttribute('aria-describedby')!)?.textContent?.trim()).toBe('Saring daftar.')
    expect(panel.contains(document.activeElement)).toBe(true)
    expect(panel.querySelector('[aria-label="Tutup"]')).not.toBeNull()
    expect(panel.querySelector('[data-ui="drawer-tabs"] [data-testid="isi-tab"]')).not.toBeNull()
    expect(panel.querySelector('[data-ui="drawer-body"] [data-testid="isian-a"]')).not.toBeNull()
    expect(panel.querySelector('[data-ui="drawer-footer"] [data-testid="terapkan"]')).not.toBeNull()
  })

  it('menempel di kanan, selebar layar di layar sempit, maksimum 640 px mulai sm; ukuran sm = 480 px', async () => {
    const w = mount(UiDrawer, { props: { open: true, title: 'Filter' }, attachTo: document.body })
    await flushPromises()
    const panel = document.querySelector('[data-ui="drawer"]') as HTMLElement
    for (const kelas of ['fixed', 'right-0', 'inset-y-0', 'w-full', 'sm:max-w-[40rem]']) expect(panel.className).toContain(kelas)
    expect(panel.querySelector('[data-ui="drawer-body"]')?.className).toContain('overflow-y-auto')
    expect(panel.querySelector('[data-ui="drawer-tabs"]')).toBeNull()
    expect(panel.querySelector('[data-ui="drawer-footer"]')).toBeNull()
    await w.setProps({ size: 'sm' })
    expect((document.querySelector('[data-ui="drawer"]') as HTMLElement).className).toContain('sm:max-w-[30rem]')
  })

  it('R1: tanpa deskripsi → tanpa aria-describedby (tidak menunjuk id yang tidak ada); dengan deskripsi → menunjuk elemennya', async () => {
    const w = mount(UiDrawer, { props: { open: true, title: 'Filter' }, attachTo: document.body })
    await flushPromises()
    const panel = document.querySelector('[data-ui="drawer"]') as HTMLElement
    expect(panel.hasAttribute('aria-describedby')).toBe(false)
    expect(document.getElementById(panel.getAttribute('aria-labelledby')!)?.textContent).toBe('Filter')
    await w.setProps({ description: 'Saring daftar.' })
    await flushPromises()
    const id = (document.querySelector('[data-ui="drawer"]') as HTMLElement).getAttribute('aria-describedby')
    expect(document.getElementById(id ?? '')?.textContent?.trim()).toBe('Saring daftar.')
  })

  it('fokus terperangkap: isi halaman di luar panel disembunyikan dari pembaca layar dan tidak bisa diklik; Tab tetap di dalam panel', async () => {
    const w = mount(Pemakai, { attachTo: document.body })
    await w.get('[data-testid="pemicu"]').trigger('click')
    await flushPromises()
    await jeda()
    const panel = document.querySelector('[role="dialog"]') as HTMLElement
    // radix Dialog modal: saudara panel diberi aria-hidden dan body dikunci (pointer-events: none).
    expect(w.element.closest('[aria-hidden="true"]') ?? (w.element.getAttribute('aria-hidden') === 'true' ? w.element : null)).not.toBeNull()
    expect(document.body.style.pointerEvents).toBe('none')
    const terakhir = panel.querySelector('[data-testid="terapkan"]') as HTMLButtonElement
    terakhir.focus()
    terakhir.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', code: 'Tab', bubbles: true, cancelable: true }))
    await flushPromises()
    expect(panel.contains(document.activeElement)).toBe(true)
    const pertama = panel.querySelector('button, input') as HTMLElement
    pertama.focus()
    pertama.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', code: 'Tab', shiftKey: true, bubbles: true, cancelable: true }))
    await flushPromises()
    expect(panel.contains(document.activeElement)).toBe(true)
  })

  it('Esc menutup panel dan fokus kembali ke pemicu', async () => {
    const w = mount(Pemakai, { attachTo: document.body })
    const pemicu = w.get('[data-testid="pemicu"]').element as HTMLButtonElement
    pemicu.focus()
    await w.get('[data-testid="pemicu"]').trigger('click')
    await flushPromises()
    esc(document.activeElement ?? document)
    await flushPromises()
    await jeda()
    expect(document.querySelector('[role="dialog"]')).toBeNull()
    expect(document.activeElement).toBe(pemicu)
  })

  it('tombol × memancarkan update:open false; tombol di footer milik pemanggil tetap bekerja', async () => {
    const w = mount(UiDrawer, { props: { open: true, title: 'Filter' }, attachTo: document.body })
    await flushPromises()
    ;(document.querySelector('[aria-label="Tutup"]') as HTMLButtonElement).click()
    await flushPromises()
    expect(w.emitted('update:open')?.[0]).toEqual([false])

    const p = mount(Pemakai, { attachTo: document.body })
    await p.get('[data-testid="pemicu"]').trigger('click')
    await flushPromises()
    ;(document.querySelector('[data-testid="terapkan"]') as HTMLButtonElement).click()
    await flushPromises()
    await jeda()
    expect(document.querySelector('[data-testid="panel"]')).toBeNull()
  })
})

describe('UiChip', () => {
  it('menampilkan label; tombol × adalah <button> berlabel "Hapus <label>" dan memancarkan remove', async () => {
    const w = mount(UiChip, { props: { label: 'Status: Aktif', testid: 'chip-status' } })
    expect(w.attributes('data-testid')).toBe('chip-status')
    expect(w.text()).toBe('Status: Aktif')
    const hapus = w.get('button')
    expect(hapus.attributes('type')).toBe('button')
    expect(hapus.attributes('aria-label')).toBe('Hapus Status: Aktif')
    expect(hapus.attributes('tabindex')).toBeUndefined()
    expect(hapus.classes()).toContain('focus-visible:ring-2')
    expect(hapus.get('svg').attributes('aria-hidden')).toBe('true')
    await hapus.trigger('click')
    expect(w.emitted('remove')).toHaveLength(1)
  })

  it('hapus lewat keyboard: tombol × menerima fokus dan aktivasi tombol (Enter/Spasi = klik bawaan <button>) memancarkan remove', async () => {
    // Enter/Spasi pada <button> diterjemahkan browser menjadi `click`; jsdom tidak menirunya dari keydown, jadi aktivasi
    // diuji lewat `click()` pada tombol yang sedang berfokus.
    const w = mount(UiChip, { props: { label: 'Jenis: PNS' }, attachTo: document.body })
    const hapus = w.get('button').element as HTMLButtonElement
    hapus.focus()
    expect(document.activeElement).toBe(hapus)
    ;(document.activeElement as HTMLButtonElement).click()
    expect(w.emitted('remove')).toHaveLength(1)
  })

  it('removeLabel mengganti label tombol; slot bawaan menggantikan teks', () => {
    const w = mount(UiChip, { props: { label: 'x', removeLabel: 'Hapus filter Unit Kerja' }, slots: { default: 'Unit: <b>Contoh</b>' } })
    expect(w.get('button').attributes('aria-label')).toBe('Hapus filter Unit Kerja')
    expect(w.text()).toContain('Unit:')
    expect(w.find('b').exists()).toBe(true)
  })

  it('removable=false: tanpa tombol; disabled: tombol nonaktif dan tidak memancarkan remove', async () => {
    const statis = mount(UiChip, { props: { label: 'Aktif', removable: false } })
    expect(statis.find('button').exists()).toBe(false)

    const mati = mount(UiChip, { props: { label: 'Aktif', disabled: true } })
    expect(mati.get('button').attributes('disabled')).toBeDefined()
    await mati.get('button').trigger('click')
    expect(mati.emitted('remove')).toBeUndefined()
  })
})

describe('UiSortableTh', () => {
  const pasang = (props: Record<string, unknown>, attrs: Record<string, unknown> = {}) =>
    mount(
      defineComponent({
        components: { UiSortableTh },
        setup: () => ({ props, attrs }),
        template: `<table><thead><tr><UiSortableTh v-bind="{ ...props, ...attrs }" @sort="$emit('sort')" /></tr></thead></table>`,
        emits: ['sort'],
      }),
    )

  it('bisa diurutkan dan tidak aktif: th scope=col aria-sort="none", tombol berlabel judul, ikon netral', async () => {
    const w = pasang({ label: 'Jabatan', testid: 'urut-jabatan' }, { class: 'bg-slate-50 px-4' })
    const th = w.get('th')
    expect(th.attributes('scope')).toBe('col')
    expect(th.attributes('aria-sort')).toBe('none')
    expect(th.classes()).toEqual(expect.arrayContaining(['bg-slate-50', 'px-4']))
    const tombol = th.get('button')
    expect(tombol.attributes('type')).toBe('button')
    expect(tombol.attributes('data-testid')).toBe('urut-jabatan')
    expect(tombol.text()).toBe('Jabatan')
    expect(tombol.classes()).toContain('focus-visible:ring-2')
    expect(tombol.find('[data-ikon="netral"]').attributes('aria-hidden')).toBe('true')
    await tombol.trigger('click')
    expect(w.emitted('sort')).toHaveLength(1)
  })

  it('aktif naik/turun: aria-sort ascending/descending dan ikon panah yang sesuai', () => {
    const naik = pasang({ label: 'Jabatan', active: true, order: 'asc' })
    expect(naik.get('th').attributes('aria-sort')).toBe('ascending')
    expect(naik.find('[data-ikon="naik"]').exists()).toBe(true)
    expect(naik.find('[data-ikon="netral"]').exists()).toBe(false)

    const turun = pasang({ label: 'Jabatan', active: true, order: 'desc' })
    expect(turun.get('th').attributes('aria-sort')).toBe('descending')
    expect(turun.find('[data-ikon="turun"]').exists()).toBe(true)
  })

  it('sortable=false: teks biasa tanpa tombol dan tanpa aria-sort', () => {
    const w = pasang({ label: 'Agama', sortable: false })
    const th = w.get('th')
    expect(th.attributes('aria-sort')).toBeUndefined()
    expect(th.find('button').exists()).toBe(false)
    expect(th.text()).toBe('Agama')
  })
})
