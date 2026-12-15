#!/usr/bin/env node
/**
 * WCAG 2.2 contrast check for the Whizzonby colour tokens (app/globals.css).
 * Text pairs need at least 4.5:1 (AA, normal text); non-text UI boundaries and focus indicators need at least 3:1.
 * Exits non-zero if any required pair fails. Run with `pnpm check:contrast` (CI runs it too).
 */
const lum = (hex) => {
  const c = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
    .map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
  return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]
}
const ratio = (a, b) => {
  const [x, y] = [lum(a), lum(b)].sort((p, q) => q - p)
  return (x + 0.05) / (y + 0.05)
}

/** [description, foreground, background, minimum] */
const pairs = [
  ["Charcoal text on white", "#202830", "#FFFFFF", 4.5],
  ["Charcoal text on warm white", "#202830", "#F5F5F0", 4.5],
  ["Navy text on white", "#10243A", "#FFFFFF", 4.5],
  ["Corporate Blue link on white", "#235B80", "#FFFFFF", 4.5],
  ["Corporate Blue link on warm white", "#235B80", "#F5F5F0", 4.5],
  ["Teal eyebrow on white", "#176B60", "#FFFFFF", 4.5],
  ["Teal eyebrow on warm white", "#176B60", "#F5F5F0", 4.5],
  ["Light teal eyebrow on navy", "#8FD3C6", "#10243A", 4.5],
  ["White on navy (primary button)", "#FFFFFF", "#10243A", 4.5],
  ["White on navy hover", "#FFFFFF", "#0A1828", 4.5],
  ["White on Corporate Blue (secondary button)", "#FFFFFF", "#235B80", 4.5],
  ["White on blue hover", "#FFFFFF", "#1B4A69", 4.5],
  ["White on teal", "#FFFFFF", "#176B60", 4.5],
  ["Warm white text on navy", "#F5F5F0", "#10243A", 4.5],
  ["Muted text on white", "#4B5663", "#FFFFFF", 4.5],
  ["Muted text on warm white", "#4B5663", "#F5F5F0", 4.5],
  ["Muted text on navy", "#B8C4D1", "#10243A", 4.5],
  ["Input border on white (non-text)", "#7B8794", "#FFFFFF", 3],
  ["Input border on warm white (non-text)", "#7B8794", "#F5F5F0", 3],
  ["Focus ring on white (non-text)", "#235B80", "#FFFFFF", 3],
  ["Focus ring on navy (non-text)", "#F2C14E", "#10243A", 3],
  ["Success text on success surface", "#146152", "#E7F3F0", 4.5],
  ["Warning text on warning surface", "#7A4B00", "#FDF3DC", 4.5],
  ["Error text on white", "#B3261E", "#FFFFFF", 4.5],
  ["Error text on error surface", "#B3261E", "#FCEBEA", 4.5],
  ["Info text on info surface", "#1D4E6E", "#E8F0F6", 4.5],
  ["Logo violet mark on white (non-text, logo)", "#7C4DFF", "#FFFFFF", 3],
  ["Brand violet accent rule on warm white (non-text)", "#7C4DFF", "#F5F5F0", 3],
  ["Violet ink text on white", "#5B2EE0", "#FFFFFF", 4.5],
  ["Violet ink text on warm white", "#5B2EE0", "#F5F5F0", 4.5],
  ["Light violet text on navy", "#B9A2FF", "#10243A", 4.5],
  // Disabled controls are exempt from WCAG contrast (1.4.3); reported for information.
  ["Disabled text on disabled surface (exempt)", "#6B7580", "#EEF0F2", 0],
]

let failed = 0
for (const [name, fg, bg, min] of pairs) {
  const r = ratio(fg, bg)
  const ok = r >= min
  if (!ok) failed++
  console.log(`${ok ? "PASS" : "FAIL"}  ${r.toFixed(2).padStart(5)}:1  (min ${min})  ${name}`)
}
if (failed) {
  console.error(`\n${failed} colour pair(s) below the WCAG threshold.`)
  process.exit(1)
}
