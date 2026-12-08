/** UiTextarea — prop aditif CR-232: `testid` (textarea + `<testid>-error`) dan `ariaRequired` (menimpa turunan `required`). */
import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import UiTextarea from '../UiTextarea.vue'

const tampil = (props: Record<string, unknown>) => mount(UiTextarea, { props: { label: 'Alasan', ...props } })

describe('UiTextarea — testid', () => {
  it('testid dipasang pada textarea dan pesan galat memakai `<testid>-error`', () => {
    const w = tampil({ testid: 'alasan', error: 'Wajib diisi.' })
    expect(w.get('textarea').attributes('data-testid')).toBe('alasan')
    const galat = w.get('[data-testid="alasan-error"]')
    expect(galat.text()).toContain('Wajib diisi.')
    expect(galat.attributes('role')).toBe('alert')
  })

  it('tanpa testid tidak ada atribut data-testid (textarea maupun galat)', () => {
    const w = tampil({ error: 'Wajib diisi.' })
    expect(w.get('textarea').attributes('data-testid')).toBeUndefined()
    expect(w.find('[role="alert"]').attributes('data-testid')).toBeUndefined()
  })
})

describe('UiTextarea — aria-required', () => {
  it('required → aria-required "true" (default)', () => {
    expect(tampil({ required: true }).get('textarea').attributes('aria-required')).toBe('true')
  })

  it('tanpa required → atribut tidak ada', () => {
    expect(tampil({}).get('textarea').attributes('aria-required')).toBeUndefined()
  })

  it('ariaRequired=false menimpa required → "false"', () => {
    expect(tampil({ required: true, ariaRequired: false }).get('textarea').attributes('aria-required')).toBe('false')
  })

  it('ariaRequired=true tanpa required → "true"', () => {
    expect(tampil({ ariaRequired: true }).get('textarea').attributes('aria-required')).toBe('true')
  })
})
