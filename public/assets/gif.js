/**
 * Recadre un GIF animé sans perte : chaque image est décodée, découpée puis recodée avec les mêmes couleurs.
 * Les durées, la boucle, la transparence et l'enchaînement des images ne changent pas.
 */
export async function cropGif(data, X, Y, W, H, pause = async () => {}) {
  const bad = () => new Error('Ce GIF est abîmé et ne peut pas être recadré.');
  if (data.length < 14 || String.fromCharCode(...data.subarray(0, 4)) !== 'GIF8') throw bad();
  const out = [], u16 = (p) => data[p] | data[p + 1] << 8, two = (n) => [n & 255, n >> 8];
  const table = (flags) => (flags & 128 ? 3 << (flags & 7) + 1 : 0);
  const skip = (p) => { while (p < data.length && data[p]) p += data[p] + 1; return p + 1; }; // fin d'une suite de blocs
  let at = 13 + table(data[10]), control = null, frames = 0;
  out.push(Uint8Array.from([...data.subarray(0, 6), ...two(W), ...two(H), ...data.subarray(10, 13)]), data.slice(13, at));

  while (at < data.length && data[at] !== 0x3b) {
    if (data[at] === 0x21) {
      const end = skip(at + 2), kind = data[at + 1];
      if (kind === 0xf9) control = data.slice(at, end); // durée et transparence de l'image suivante
      else if (kind === 0xff && /^(NETSCAPE2\.0|ANIMEXTS1\.0)$/.test(String.fromCharCode(...data.subarray(at + 3, at + 14)))) out.push(data.slice(at, end)); // boucle
      else if (kind === 0x01) control = null;
      at = end;
      continue;
    }
    if (data[at] !== 0x2c) { if (frames) break; throw bad(); }
    const left = u16(at + 1), top = u16(at + 3), w = u16(at + 5), h = u16(at + 7), flags = data[at + 9], start = at + 10 + table(flags), end = skip(start + 1);
    if (!w || !h || start >= data.length) { if (frames) break; throw bad(); }
    const colors = data.slice(at + 10, start), clear = control && control[3] & 1 ? control[6] : -1;
    const x0 = Math.max(left, X), y0 = Math.max(top, Y), cw = Math.min(left + w, X + W) - x0, ch = Math.min(top + h, Y + H) - y0;
    let box, pixels, bits = Math.max(2, data[start]);
    if (cw > 0 && ch > 0) {
      const all = decode(data, start, w * h, Math.max(clear, 0)), row = flags & 64 ? interlaced(h) : null;
      pixels = new Uint8Array(cw * ch);
      for (let y = 0; y < ch; y++) { const line = y0 - top + y, from = (row ? row[line] : line) * w + x0 - left; pixels.set(all.subarray(from, from + cw), y * cw); }
      box = [x0 - X, y0 - Y, cw, ch];
    } else {
      // Rien ne change dans la zone gardée : un point transparent conserve la durée.
      control = control || Uint8Array.from([0x21, 0xf9, 4, 0, 0, 0, 0, 0]);
      control[3] = 1 << 2 | 1;
      control[6] = 0;
      pixels = new Uint8Array(1);
      box = [0, 0, 1, 1];
      bits = 2;
    }
    if (control) out.push(control);
    out.push(Uint8Array.from([0x2c, ...box.flatMap(two), flags & ~64]), colors, encode(pixels, bits));
    control = null;
    at = end;
    if (++frames % 4 === 0) await pause();
  }
  if (!frames) throw bad();
  out.push(Uint8Array.of(0x3b));
  return new Blob(out, { type: 'image/gif' });
}

/** Position, dans un GIF entrelacé, de chaque ligne de l'image. */
function interlaced(h) {
  const row = new Uint32Array(h);
  let n = 0;
  for (const [from, step] of [[0, 8], [4, 8], [2, 4], [1, 2]]) for (let y = from; y < h; y += step) row[y] = n++;
  return row;
}

function decode(data, p, count, fill) {
  const min = data[p++], px = new Uint8Array(count).fill(fill), clear = 1 << min, stop = clear + 1;
  if (min > 11) throw new Error('Ce GIF est abîmé et ne peut pas être recadré.');
  const prefix = new Uint16Array(4096), suffix = new Uint8Array(4096), stack = new Uint8Array(4097);
  for (let i = 0; i < clear; i++) suffix[i] = i;
  let size = min + 1, next = stop + 1, old = -1, first = 0, n = 0, buf = 0, have = 0, left = 0;
  while (n < count) {
    while (have < size) {
      if (!left) { left = data[p++]; if (!left) return px; }
      if (p >= data.length) return px;
      buf |= data[p++] << have;
      have += 8;
      left--;
    }
    let code = buf & (1 << size) - 1;
    buf >>>= size;
    have -= size;
    if (code === stop) break;
    if (code === clear) { size = min + 1; next = stop + 1; old = -1; continue; }
    if (old < 0) {
      if (code > stop) break;
      px[n++] = first = suffix[code];
      old = code;
      continue;
    }
    if (code > next) break;
    const now = code;
    let s = 0;
    if (code === next) { stack[s++] = first; code = old; }
    while (code > stop) { stack[s++] = suffix[code]; code = prefix[code]; }
    first = suffix[code];
    stack[s++] = first;
    if (next < 4096) {
      prefix[next] = old;
      suffix[next++] = first;
      if (next === 1 << size && size < 12) size++;
    }
    old = now;
    while (s && n < count) px[n++] = stack[--s];
  }
  return px;
}

function encode(px, min) {
  const clear = 1 << min, stop = clear + 1, keys = new Int32Array(16384), codes = new Uint16Array(16384);
  let bytes = new Uint8Array(px.length + 1024), n = 2, block = 1, size = min + 1, next = stop + 1, buf = 0, have = 0;
  bytes[0] = min; // bytes[block] reçoit la longueur de chaque bloc de 255 octets au plus
  const byte = (b) => {
    if (n - block > 255) { bytes[block] = 255; block = n++; }
    if (n + 4 > bytes.length) { const more = new Uint8Array(bytes.length * 2); more.set(bytes); bytes = more; }
    bytes[n++] = b;
  };
  const emit = (code) => { buf |= code << have; have += size; while (have >= 8) { byte(buf & 255); buf >>>= 8; have -= 8; } };
  emit(clear);
  let prefix = px[0];
  for (let i = 1; i < px.length; i++) {
    const key = (prefix << 8 | px[i]) + 1;
    let slot = Math.imul(key, 0x9e3779b1) >>> 18;
    while (keys[slot] && keys[slot] !== key) slot = slot + 1 & 16383;
    if (keys[slot]) { prefix = codes[slot]; continue; }
    emit(prefix);
    if (next < 4096) {
      if (next === 1 << size) size++;
      keys[slot] = key;
      codes[slot] = next++;
    } else { emit(clear); keys.fill(0); size = min + 1; next = stop + 1; }
    prefix = px[i];
  }
  emit(prefix);
  if (next === 1 << size && size < 12) size++;
  emit(stop);
  if (have) byte(buf & 255);
  bytes[block] = n - block - 1;
  bytes[n++] = 0;
  return bytes.slice(0, n);
}
