/**
 * CR-212: batas keras jumlah karakter (code point, seperti `mb_strlen` BE) lewat `FormField` `maxChars` — ketikan ke-(maks+1)
 * ditolak, tempelan dipotong di batas pada posisi kursor, emoji dihitung 1, penghitung "n/maks" terhubung aria-describedby.
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import { defineComponent, h, ref, withDirectives } from 'vue'

import { loginSchema } from '@/features/auth/schemas/login.schema'
import { userCreateSchema } from '@/features/auth/schemas/user.schema'
import FormField from '@/shared/components/FormField.vue'

import { panjangKarakter, potongKarakter, teksHitung, vBatasKarakter } from '../batasKarakter'
import UiSearchInput from '../UiSearchInput.vue'
import UiTextField from '../UiTextField.vue'

const MAKS = 10

function pasang(awal = '', props: Record<string, unknown> = {}) {
  const nilai = ref(awal)
  const Host = defineComponent({
    setup: () => () =>
      h(FormField, {
        label: 'Balasan',
        type: 'textarea',
        maxChars: MAKS,
        hint: 'Maksimal 10 karakter.',
        modelValue: nilai.value,
        'onUpdate:modelValue': (v: string) => (nilai.value = v),
        ...props,
      }),
  })
  const w = mount(Host, { attachTo: document.body })
  return { w, nilai, area: () => w.get('textarea').element as HTMLTextAreaElement }
}

function ketik(el: HTMLTextAreaElement, data: string, inputType = 'insertText'): boolean {
  const ev = new InputEvent('beforeinput', { data, inputType, bubbles: true, cancelable: true })
  el.dispatchEvent(ev)
  if (ev.defaultPrevented) return false
  el.setRangeText(data, el.selectionStart, el.selectionEnd, 'end')
  el.dispatchEvent(new InputEvent('input', { data, inputType, bubbles: true }))
  return true
}

function tempel(el: HTMLTextAreaElement, teks: string): void {
  const ev = new Event('paste', { bubbles: true, cancelable: true })
  Object.defineProperty(ev, 'clipboardData', { value: { getData: () => teks } })
  el.dispatchEvent(ev)
  if (!ev.defaultPrevented) {
    el.setRangeText(teks, el.selectionStart, el.selectionEnd, 'end')
    el.dispatchEvent(new InputEvent('input', { inputType: 'insertFromPaste', bubbles: true }))
  }
}

describe('batasKarakter (CR-212)', () => {
  it('menghitung per code point: emoji & aksara di luar BMP = 1', () => {
    expect(panjangKarakter('abc')).toBe(3)
    expect(panjangKarakter('😀😀')).toBe(2)
    expect('😀😀'.length).toBe(4)
    expect(potongKarakter('a😀b😀c', 3)).toBe('a😀b')
    expect(teksHitung(5000, 5000)).toBe('5.000/5.000')
  })

  it('ketik: karakter ke-(maks+1) tidak masuk; nilai & penghitung tetap', async () => {
    const { w, nilai, area } = pasang('123456789')
    area().setSelectionRange(9, 9)
    expect(ketik(area(), '0')).toBe(true)
    await w.vm.$nextTick()
    expect(nilai.value).toBe('1234567890')
    area().setSelectionRange(10, 10)
    expect(ketik(area(), 'X')).toBe(false)
    expect(ketik(area(), '\n', 'insertLineBreak')).toBe(false)
    await w.vm.$nextTick()
    expect(nilai.value).toBe('1234567890')
    expect(w.get('[data-ui="hitung-karakter"]').text()).toBe('10/10')
  })

  it('ketik dengan seleksi: mengganti teks terpilih tetap boleh selama hasil ≤ maks', async () => {
    const { w, nilai, area } = pasang('1234567890')
    area().setSelectionRange(0, 2)
    expect(ketik(area(), 'Z')).toBe(true)
    await w.vm.$nextTick()
    expect(nilai.value).toBe('Z34567890')
  })

  it('emoji: 10 emoji (20 satuan UTF-16) masuk utuh, emoji ke-11 ditolak', async () => {
    const { w, nilai, area } = pasang('😀'.repeat(9))
    area().setSelectionRange(area().value.length, area().value.length)
    expect(ketik(area(), '😀')).toBe(true)
    await w.vm.$nextTick()
    expect(panjangKarakter(nilai.value)).toBe(10)
    expect(ketik(area(), '😀')).toBe(false)
    expect(w.get('[data-ui="hitung-karakter"]').text()).toBe('10/10')
  })

  it('tempel melebihi sisa ruang: dipotong di batas pada posisi kursor; isi sesudah kursor utuh', async () => {
    const { w, nilai, area } = pasang('abcdef')
    area().setSelectionRange(3, 3)
    tempel(area(), '0123456789')
    await w.vm.$nextTick()
    expect(nilai.value).toBe('abc0123def')
    expect(panjangKarakter(nilai.value)).toBe(MAKS)
  })

  it('tempel emoji dipotong per code point (tidak memecah pasangan surrogate)', async () => {
    const { w, nilai, area } = pasang('12345678')
    area().setSelectionRange(8, 8)
    tempel(area(), '😀😁😂')
    await w.vm.$nextTick()
    expect(nilai.value).toBe('12345678😀😁')
  })

  it('tempel yang muat dibiarkan normal', async () => {
    const { w, nilai, area } = pasang('ab')
    area().setSelectionRange(2, 2)
    tempel(area(), 'cd')
    await w.vm.$nextTick()
    expect(nilai.value).toBe('abcd')
  })

  it('pengaman input (seret-lepas/IME): isi > maks dipangkas', async () => {
    const { w, nilai, area } = pasang('')
    area().value = 'x'.repeat(15)
    area().dispatchEvent(new InputEvent('input', { inputType: 'insertFromDrop', bubbles: true }))
    await w.vm.$nextTick()
    expect(nilai.value).toBe('x'.repeat(10))
  })

  it('a11y: penghitung "n/maks" di baris bantu, terhubung aria-describedby; saat galat tetap tampil', async () => {
    const { w, area } = pasang('abc')
    const hitung = w.get('[data-ui="hitung-karakter"]')
    expect(hitung.text()).toBe('3/10')
    expect(hitung.attributes('aria-live')).toBe('polite') // CR-212 R1
    expect(w.text()).toContain('Maksimal 10 karakter.')
    // CR-229 (UiTextarea): teks bantu ikut ditautkan, bersama penghitung.
    const terkait = area().getAttribute('aria-describedby')?.split(' ') ?? []
    expect(terkait).toContain(hitung.attributes('id'))
    expect(terkait.map((i) => document.getElementById(i)?.textContent?.trim())).toContain('Maksimal 10 karakter.')

    const galat = pasang('abc', { error: 'Pesan wajib diisi.' })
    const ids = galat.area().getAttribute('aria-describedby')?.split(' ') ?? []
    expect(ids).toHaveLength(2)
    expect(galat.w.get('[role="alert"]').attributes('id')).toBe(ids[0])
    expect(galat.w.get('[data-ui="hitung-karakter"]').text()).toBe('3/10')
  })

  it('tanpa maxChars: perilaku lama (tanpa penghitung, ketikan bebas)', async () => {
    const { w, area } = pasang('1234567890', { maxChars: undefined })
    expect(w.find('[data-ui="hitung-karakter"]').exists()).toBe(false)
    area().setSelectionRange(10, 10)
    expect(ketik(area(), 'X')).toBe(true)
  })
})

describe('vBatasKarakter + maxChars komponen bersama (CR-212 R2)', () => {
  const ketikEv = (el: HTMLInputElement | HTMLTextAreaElement, data: string) => {
    const ev = new InputEvent('beforeinput', { data, inputType: 'insertText', bubbles: true, cancelable: true })
    el.dispatchEvent(ev)
    return ev.defaultPrevented
  }

  it('direktif pada <input>/<textarea> native + v-model: ketik ke-(n+1) ditolak, isi kelebihan dipotong dan v-model ikut', async () => {
    const nilai = ref('')
    const Host = defineComponent({
      directives: { batasKarakter: vBatasKarakter },
      setup: () => () =>
        h('div', [
          withDirectives(h('textarea', { value: nilai.value, onInput: (e: Event) => (nilai.value = (e.target as HTMLTextAreaElement).value) }), [[vBatasKarakter, 5]]),
        ]),
    })
    const w = mount(Host, { attachTo: document.body })
    const ta = w.get('textarea').element as HTMLTextAreaElement
    ta.value = '😀😀😀😀😀😀😀'
    ta.dispatchEvent(new Event('input', { bubbles: true }))
    await w.vm.$nextTick()
    expect(nilai.value).toBe('😀😀😀😀😀')
    ta.setSelectionRange(ta.value.length, ta.value.length)
    expect(ketikEv(ta, 'x')).toBe(true)
  })

  it.each([
    ['UiTextField', UiTextField, { label: 'Nama' }, 'input'],
    ['UiSearchInput', UiSearchInput, {}, 'input'],
    ['UiTextField suggestions (UiCombobox)', UiTextField, { label: 'Akun', suggestions: ['a'] }, 'input[role="combobox"]'],
  ])('%s maxChars=3: tempel/ketik dibatasi code point', async (_n, komp, props, sel) => {
    const nilai = ref('')
    const Host = defineComponent({
      setup: () => () => h(komp as never, { ...props, maxChars: 3, modelValue: nilai.value, 'onUpdate:modelValue': (v: string) => (nilai.value = v) }),
    })
    const w = mount(Host, { attachTo: document.body })
    const el = w.get(sel).element as HTMLInputElement
    el.value = 'abcdef'
    el.dispatchEvent(new Event('input', { bubbles: true }))
    await w.vm.$nextTick()
    expect(nilai.value).toBe('abc')
    el.setSelectionRange(3, 3)
    expect(ketikEv(el, 'z')).toBe(true)
    expect(el.getAttribute('maxlength')).toBeNull()
  })

  it('FormField tipe teks meneruskan maxChars ke UiTextField (tanpa penghitung)', async () => {
    const nilai = ref('')
    const Host = defineComponent({
      setup: () => () => h(FormField, { label: 'Nama', maxChars: 4, modelValue: nilai.value, 'onUpdate:modelValue': (v: string) => (nilai.value = v) }),
    })
    const w = mount(Host, { attachTo: document.body })
    const el = w.get('input').element as HTMLInputElement
    el.value = '123456'
    el.dispatchEvent(new Event('input', { bubbles: true }))
    await w.vm.$nextTick()
    expect(nilai.value).toBe('1234')
    expect(w.find('[data-ui="hitung-karakter"]').exists()).toBe(false)
  })
})

describe('skema zod menghitung code point seperti BE (CR-212 R2)', () => {
  it('nama akun 150 emoji lolos (UTF-16 = 300), 151 ditolak', () => {
    const lolos = userCreateSchema.safeParse({ name: '😀'.repeat(150), username: 'uji', user_level: 1, password: 'Rahasia#2026x' })
    expect(lolos.success || !lolos.error.issues.some((i) => i.path[0] === 'name')).toBe(true)
    const gagal = userCreateSchema.safeParse({ name: '😀'.repeat(151), username: 'uji', user_level: 1, password: 'Rahasia#2026x' })
    expect(gagal.success).toBe(false)
    expect(gagal.error?.issues.some((i) => i.path[0] === 'name' && i.message.includes('maksimal 150'))).toBe(true)
  })

  it('username login 100 emoji lolos batas, 101 ditolak', () => {
    const pesan = (u: string) => loginSchema.safeParse({ username: u, password: 'x', captcha_token: 'x' }).error?.issues.map((i) => i.message) ?? []
    expect(pesan('😀'.repeat(100))).not.toContain('Username maksimal 100 karakter.')
    expect(pesan('😀'.repeat(101))).toContain('Username maksimal 100 karakter.')
  })
})
