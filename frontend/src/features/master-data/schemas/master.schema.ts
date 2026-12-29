/**
 * Skema Zod form master generik (ADR-026), dibangun dari metadata master (GET /master/meta).
 * Mengikuti rules backend BaseMasterController::rules() + MasterField::validationRules(); keunikan & induk aktif
 * tetap divalidasi backend (422 → field).
 */
import { z } from 'zod'

import { utf8ByteLength } from '@/shared/utils/byteLength'

import type { MasterFieldMeta, MasterMeta, MasterRow } from '../types'
import { panjangKarakter } from '@/shared/ui/batasKarakter'

/** Sama dengan regex backend: huruf/angka/titik/strip/garis bawah, tanpa spasi. */
export const MASTER_CODE_PATTERN = /^[A-Za-z0-9._-]+$/

/** CR-026: kode angka ber-`id_range` — bilangan bulat positif tanpa nol di depan (sama dengan regex backend). */
export const MASTER_RANGE_CODE_PATTERN = /^[1-9][0-9]*$/

/** Batas bawaan field `html` bila meta tidak menyebut `max_bytes` (SPEC DBV-002 E3: 1.000.000 byte). */
export const MASTER_HTML_MAX_BYTES = 1_000_000

/** Format angka seperti pesan backend (pemisah ribuan titik, desimal koma), mis. 4.294.967.295. */
export function formatMasterNumber(value: number): string {
  return value.toLocaleString('id-ID', { maximumFractionDigits: 10 })
}

/** Nama tampilan baris sistem (sentinel LAIN-LAIN wilayah legacy, CR-010). */
export const MASTER_SYSTEM_LABEL = 'LAIN-LAIN'

/** Kode baris sistem master `entity` (meta `system_ids`), mis. ['99'] untuk provinsi. */
export function systemIdsOf(entity: string | null | undefined, all: MasterMeta[]): string[] {
  if (!entity) return []
  return all.find((m) => m.key === entity)?.system_ids ?? []
}

/** Nilai field ref (di form master `meta`) adalah kode baris sistem master rujukannya. */
export function isSystemValue(meta: MasterMeta, fieldName: string, value: string, all: MasterMeta[]): boolean {
  const field = meta.fields.find((f) => f.name === fieldName)
  return value !== '' && field?.type === 'ref' && systemIdsOf(field.entity, all).includes(value)
}

/** Mode urutan manual (CR-009): nilai `order` disimpan apa adanya, entri lain tidak digeser. */
export function isManualOrder(meta: MasterMeta): boolean {
  return meta.has_order && meta.order_mode === 'manual'
}

/**
 * Bandingkan nilai teks angka dengan batas meta. Bilangan bulat dibandingkan lewat BigInt agar kolom BIGINT/INT
 * UNSIGNED tidak kehilangan presisi; desimal lewat Number.
 */
function compareNumber(value: string, bound: number, integer: boolean): number {
  if (integer && Number.isInteger(bound)) {
    const diff = BigInt(value) - BigInt(bound)
    return diff === 0n ? 0 : diff > 0n ? 1 : -1
  }
  return Math.sign(Number(value) - bound)
}

/** Field angka (int/decimal): nilai teks, pola, lalu batas min/max dari meta (rentang tipe kolom, CR-009). */
function numberSchema(field: MasterFieldMeta): z.ZodTypeAny {
  const label = field.label
  const integer = field.type === 'int'
  const min = field.min ?? null
  const max = field.max ?? null
  // Nilai form selalu string: divalidasi sebagai teks agar '' tidak ter-coerce jadi 0.
  const pattern = integer ? (min !== null && min < 0 ? /^-?\d+$/ : /^\d+$/) : /^-?\d+(\.\d+)?$/
  const message = integer
    ? min !== null && min < 0
      ? `${label} harus bilangan bulat.`
      : `${label} harus bilangan bulat tidak negatif (tanpa desimal).`
    : `${label} harus angka.`
  let base: z.ZodTypeAny = z.string().trim().min(1, `${label} wajib diisi.`).regex(pattern, message)
  // Batas hanya dicek untuk nilai yang lolos pola (pesan pola sudah dilaporkan di atas).
  if (min !== null) {
    base = base.refine((v: string) => !pattern.test(v) || compareNumber(v, min, integer) >= 0, {
      message: `${label} minimal ${formatMasterNumber(min)}.`,
    })
  }
  if (max !== null) {
    base = base.refine((v: string) => !pattern.test(v) || compareNumber(v, max, integer) <= 0, {
      message: `${label} maksimal ${formatMasterNumber(max)}.`,
    })
  }
  return field.required ? base : z.union([z.literal(''), base]).optional()
}

function fieldSchema(field: MasterFieldMeta): z.ZodTypeAny {
  const label = field.label

  if (field.type === 'boolean') {
    // Checkbox: '1' ya / '0' tidak (backend in_list[0,1]); opsional boleh kosong (backend menyimpan 0).
    const allowed = field.required ? ['0', '1'] : ['', '0', '1']
    const message = `${label} hanya boleh ya atau tidak.`
    const base = z.string({ required_error: message }).refine((v) => allowed.includes(v), { message })
    return field.required ? base : base.optional()
  }

  if (field.type === 'ref') {
    // Kode entri master rujukan dari dropdown; keberadaan, status aktif, dan rantai dependsOn dicek backend (422).
    const base = z.string({ required_error: `${label} wajib dipilih.` }).min(1, `${label} wajib dipilih.`)
    return field.required ? base : z.string().optional()
  }

  if (field.type === 'select') {
    const values = (field.options ?? []).map((o) => o.value)
    const base = z
      .string({ required_error: `${label} wajib dipilih.` })
      .refine((v) => values.includes(v), { message: field.required ? `${label} wajib dipilih.` : `${label} tidak valid.` })
    return field.required ? base : z.union([z.literal(''), base]).optional()
  }

  if (field.type === 'int' || field.type === 'decimal') {
    return numberSchema(field)
  }

  if (field.type === 'date') {
    const base = z.string().regex(/^\d{4}-\d{2}-\d{2}$/, `${label} harus tanggal (YYYY-MM-DD).`)
    return field.required ? base : z.union([z.literal(''), base]).optional()
  }

  // text, textarea, html. Batas byte (TINYTEXT/HTML) dihitung UTF-8 seperti strlen() rule backend max_byte_length.
  const maxBytes = field.max_bytes ?? (field.type === 'html' ? MASTER_HTML_MAX_BYTES : null)
  const text = z.string({ required_error: `${label} wajib diisi.` }).trim()
  const base = field.required ? text.min(1, `${label} wajib diisi.`) : text
  const limited: z.ZodTypeAny =
    maxBytes === null
      ? base
      : base.refine((v) => utf8ByteLength(v) <= maxBytes, {
          message: `${label} maksimal ${maxBytes.toLocaleString('id-ID')} byte.`,
        })
  return field.required ? limited : limited.optional()
}

/**
 * Field yang tidak ikut terkirim di baris list admin (opsi backend `listExclude`, mis. isi artikel FAQ) — saat edit,
 * nilainya harus diambil dulu dari detail (GET master/{entity}/{id}) agar tidak terkirim kosong.
 */
export function fieldsMissingFromRow(meta: MasterMeta, row: MasterRow | null): MasterFieldMeta[] {
  if (row === null) return []
  return meta.fields.filter((field) => !Object.prototype.hasOwnProperty.call(row, field.name))
}

/**
 * @param all seluruh meta master (untuk kode sistem master rujukan field ref, CR-010). Isian `other_for` wajib hanya
 *            bila field ref-nya bernilai kode sistem (LAIN-LAIN); selain itu opsional (backend mengosongkannya).
 */
export function buildMasterSchema(meta: MasterMeta, isEdit: boolean, all: MasterMeta[] = []) {
  // CR-212 R2: panjang dihitung per code point seperti mb_strlen BE (bukan satuan UTF-16 .max()).
  const nameBase = z.string({ required_error: `${meta.name_label} wajib diisi.` }).trim()
  const nameMaks = (s: string) => panjangKarakter(s) <= meta.name_max_length
  const nameMaksPesan = `${meta.name_label} maksimal ${meta.name_max_length} karakter.`
  const shape: Record<string, z.ZodTypeAny> = {
    [meta.name_field]:
      meta.name_required === false
        ? nameBase.refine(nameMaks, nameMaksPesan).optional()
        : nameBase.min(1, `${meta.name_label} wajib diisi.`).refine(nameMaks, nameMaksPesan),
  }

  if (meta.has_order) {
    let order = z.coerce.number().int('Urutan harus bilangan bulat.').min(1, 'Urutan minimal 1.')
    // Mode manual: nilai disimpan apa adanya, jadi dibatasi tipe kolom `order` (mode shift dijepit ke jumlah entri).
    const orderMax = isManualOrder(meta) ? (meta.order_max ?? null) : null
    if (orderMax !== null) order = order.max(orderMax, `Urutan maksimal ${formatMasterNumber(orderMax)}.`)
    shape.order = z.union([z.literal(''), order]).optional()
  }

  // Kode hanya diinput saat tambah dan hanya untuk master ber-PK string (AUTO_INCREMENT diberikan database). Master
  // code_as_name (CR-026): key kode = key nama, jadi rule kode di bawah menggantikan rule nama saat tambah.
  if (!isEdit && !meta.auto_increment) {
    const codeLabel = meta.code_as_name ? meta.name_label : 'Kode'
    const code = z.string({ required_error: `${codeLabel} wajib diisi.` }).trim().min(1, `${codeLabel} wajib diisi.`)
    const range = meta.id_range ?? null
    shape[meta.primary_key] =
      meta.id_digits !== null
        ? // Kode wilayah legacy: tepat N digit angka tanpa titik (sama dengan rules backend).
          code.regex(new RegExp(`^[0-9]{${meta.id_digits}}$`), `Kode harus tepat ${meta.id_digits} digit angka.`)
        : range !== null
          ? // Kode angka dalam rentang (CR-026): tanpa nol di depan ('07' bukan 7), lalu batas [min, max].
            code
              .regex(MASTER_RANGE_CODE_PATTERN, `${codeLabel} harus bilangan bulat ${range[0]} sampai ${range[1]} (tanpa nol di depan).`)
              .refine((v) => !MASTER_RANGE_CODE_PATTERN.test(v) || (Number(v) >= range[0] && Number(v) <= range[1]), {
                message: `${codeLabel} harus bilangan bulat ${range[0]} sampai ${range[1]}.`,
              })
          : code
              .regex(MASTER_CODE_PATTERN, 'Kode hanya boleh huruf, angka, titik, strip, atau garis bawah (tanpa spasi).')
              .refine((s) => panjangKarakter(s) <= meta.id_max_length, `Kode maksimal ${meta.id_max_length} karakter.`)
  }

  if (meta.parent) {
    // Pesan memakai label master induk = label dropdown di form, mis. "Kecamatan wajib dipilih." (CR-038, F-UI-3).
    const parentEntity = meta.parent.entity
    const parentLabel = all.find((m) => m.key === parentEntity)?.label ?? 'Induk'
    const message = `${parentLabel} wajib dipilih.`
    shape[meta.parent.field] = z.string({ required_error: message }).min(1, message)
  }

  for (const field of meta.fields) {
    shape[field.name] = fieldSchema(field)
  }

  const otherFields = meta.fields.filter((f) => f.other_for)
  if (otherFields.length === 0) return z.object(shape)

  return z.object(shape).superRefine((values: Record<string, unknown>, ctx) => {
    for (const field of otherFields) {
      const target = field.other_for ?? ''
      const targetValue = String(values[target] ?? '')
      if (isSystemValue(meta, target, targetValue, all) && String(values[field.name] ?? '').trim() === '') {
        ctx.addIssue({ code: z.ZodIssueCode.custom, path: [field.name], message: `${field.label} wajib diisi.` })
      }
    }
  })
}

/**
 * Rantai leluhur master (dari akar ke induk langsung), mis. kelurahan → [provinsi, kabupaten-kota, kecamatan].
 * Dipakai untuk dropdown berjenjang di form & filter.
 */
export function ancestorChain(meta: MasterMeta, all: MasterMeta[]): MasterMeta[] {
  const byKey = new Map(all.map((m) => [m.key, m]))
  const chain: MasterMeta[] = []
  let current = meta.parent ? byKey.get(meta.parent.entity) : undefined
  const seen = new Set<string>()
  while (current && !seen.has(current.key)) {
    seen.add(current.key)
    chain.unshift(current)
    current = current.parent ? byKey.get(current.parent.entity) : undefined
  }
  return chain
}

/**
 * Nama turunan berformat JSON array nama (kolom `*_desc` legacy G-03, mis. `["Kantor Pusat","Gedung A"]`) → teks
 * "Kantor Pusat, Gedung A". Nilai yang bukan JSON array (data lama berupa teks biasa) ditampilkan apa adanya.
 */
export function formatDerivedName(value: string): string {
  const text = value.trim()
  if (!text.startsWith('[')) return value
  try {
    const parsed: unknown = JSON.parse(text)
    if (!Array.isArray(parsed)) return value
    return parsed.map((item) => String(item)).join(', ')
  } catch {
    return value
  }
}

const NAMA_HARI = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu']

/** "1,3" → "Senin, Rabu"; kosong = setiap hari (G3-FR-13). */
export function formatHariBerlaku(value: string): string {
  return value.trim() === '' ? 'Setiap hari' : value.split(',').map((n) => NAMA_HARI[Number(n) - 1] ?? n).join(', ')
}

/** Kolom keterangan tambahan di daftar master yang namanya saja tidak cukup membedakan baris (CR-390, U-56). */
export const KOLOM_TAMBAHAN: Record<string, ReadonlyArray<{ key: string; label: string; format?: (value: string) => string }>> = {
  'aturan-lokasi-presensi': [
    { key: 'target_uns_desc', label: 'Unit/Satker', format: formatDerivedName },
    { key: 'target_jp_desc', label: 'Jenis Pegawai', format: formatDerivedName },
    { key: 'hari_berlaku', label: 'Hari Berlaku', format: formatHariBerlaku },
    { key: 'keterangan', label: 'Keterangan' },
  ],
  pangkat: [
    { key: 'pangkat', label: 'Pangkat' },
    { key: 'cpns', label: 'Jenis', format: (v) => ({ '1': 'CPNS', '2': 'PNS' })[v] ?? v },
  ],
}
