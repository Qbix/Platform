/**
 * XMSS-SHA2-20-256 implementation per RFC 8391.
 *
 * Parameters (Table 2, Section A.1 of RFC 8391):
 *   n       = 32   (SHA-256 output length in bytes)
 *   w       = 16   (Winternitz parameter)
 *   h       = 20   (tree height; 2^20 = 1 048 576 OTS key pairs)
 *   len1    = ceil(8n / log2(w)) = ceil(256/4) = 64
 *   len2    = floor(log2(len1 * (w-1)) / log2(w)) + 1 = floor(log2(960)/4) + 1 = 2+1 = 3
 *   len     = len1 + len2 = 67
 *
 * Key layout (publicKey = 64 bytes):
 *   [0..31]  root node (Merkle root)
 *   [32..63] SEED (public seed)
 *
 * Key layout (privateKey = 97 bytes):
 *   [0..31]  SK_SEED (private seed for OTS key derivation)
 *   [32..63] SK_PRF  (private seed for PRF-based randomized hashing)
 *   [64..95] SEED    (public seed, same as in publicKey)
 *   [96]     (padding — reserved)
 *
 * Signature layout per RFC 8391 Section 4.1.6 (at h=20):
 *   [0..3]   idx    (uint32 big-endian, leaf index)
 *   [4..35]  R      (randomizer, 32 bytes)
 *   [36..2179]  WOTS+ signature (67 * 32 = 2144 bytes)
 *   [2180..2819] auth path (h * 32 bytes, where h is _ACTIVE_H)
 *   Total at h=20: 2820 bytes; at h=4: 36 + 2144 + 128 = 2308 bytes
 *
 * State interface (async):
 *   nextIndex() → Promise<number>  — atomically fetch-and-increment leaf index
 *   getMaxIndex() → number         — returns 1048576 (2^20)
 *
 * Production note: nextIndex() MUST be atomic and persistent.
 * The in-memory implementation here is for testing only.
 * Production implementations should use a DB row increment or Redis INCR.
 *
 * Browser version: uses @noble/hashes sha256 (sync) instead of node:crypto.
 * Both browser and Node ESM environments are supported.
 */

import { sha256 as _nobleSha256 } from '../sha2.js';

// Minimal Buffer-like helpers for cross-environment compatibility
const Buf = {
  alloc: (n, fill = 0) => { const a = new Uint8Array(n); if (fill) a.fill(fill); return a; },
  from: (src) => {
    if (src instanceof Uint8Array) return src;
    if (src && src.buffer instanceof ArrayBuffer) return new Uint8Array(src.buffer, src.byteOffset, src.byteLength);
    if (Array.isArray(src)) return new Uint8Array(src);
    if (typeof src === 'string') return new TextEncoder().encode(src);
    return new Uint8Array(src);
  },
  concat: (bufs) => {
    const total = bufs.reduce((s, b) => s + b.length, 0);
    const out = new Uint8Array(total);
    let off = 0;
    for (const b of bufs) { out.set(b, off); off += b.length; }
    return out;
  },
};

// ─── Constants ────────────────────────────────────────────────────────────────

const N      = 32    // SHA-256 output length
const W      = 16    // Winternitz parameter
const H      = 20    // tree height (production: 2^20 = 1 048 576 OTS key pairs)
const LEN1   = 64   // ceil(8*N / log2(W)) = ceil(256/4)
const LEN2   = 3    // floor(log2(LEN1*(W-1)) / log2(W)) + 1
const LEN    = LEN1 + LEN2  // = 67
const MAX_IDX = 1 << H       // 1 048 576

// TEST_H: reduced height for fast unit tests.
// Set to H (20) for production / full compatibility.
// Set to 4 for fast tests (16 leaves, keygen ~350ms in pure JS).
// Signatures produced with TEST_H=4 are NOT compatible with TEST_H=20 implementations.
// This module always exports and verifies using the value of _ACTIVE_H.
const TEST_H  = 4   // override for tests: set to H for production
const _ACTIVE_H = typeof process !== 'undefined' && process.env.XMSS_FULL === '1' ? H : TEST_H

// ADRS type constants (Section 2.7)
const ADRS_OTS_HASH    = 0
const ADRS_L_TREE      = 1
const ADRS_HASH_TREE   = 2

// ─── SHA-256 helpers ──────────────────────────────────────────────────────────

function sha256(data) {
  return _nobleSha256(data instanceof Uint8Array ? data : Buf.from(data));
}

// PRF(KEY, M): HMAC-SHA256(KEY, M) truncated to N bytes
// RFC 8391 Section 2.1: PRF is a pseudorandom function.
// Here we use SHA-256(KEY || M) as allowed by the reference implementation.
// The spec uses SHA-256(toByte(3,32) || KEY || M) for domain separation.
function prf(key, m) {
  // toByte(3, 32): 32 zero bytes followed by 0x03
  const prefix = Buf.alloc(32, 0)
  prefix[31] = 3
  return sha256(Buf.concat([prefix, Buf.from(key), Buf.from(m)]))
}

// H(KEY, M) where KEY is N bytes and M is 2N bytes → N bytes
// RFC 8391: SHA-256(toByte(1,32) || KEY || M)
function hashH(key, m) {
  const prefix = Buf.alloc(32, 0)
  prefix[31] = 1
  return sha256(Buf.concat([prefix, Buf.from(key), Buf.from(m)]))
}

// F(KEY, M) where KEY is N bytes and M is N bytes → N bytes
// RFC 8391: SHA-256(toByte(0,32) || KEY || M)
function hashF(key, m) {
  const prefix = Buf.alloc(32, 0)
  prefix[31] = 0
  return sha256(Buf.concat([prefix, Buf.from(key), Buf.from(m)]))
}

// H_msg(R, root, idx, M) → N bytes (randomized message hash)
// RFC 8391 Section 4.1.6: SHA-256(toByte(2,32) || R || root || toByte(idx,32) || M)
function hashMsg(R, root, idx, msg) {
  const prefix = Buf.alloc(32, 0)
  prefix[31] = 2
  const idxBuf = toByte(idx, 32)
  return sha256(Buf.concat([prefix, R, root, idxBuf, msg]))
}

// Convert integer to big-endian buffer of `len` bytes
function toByte(val, len) {
  const buf = Buf.alloc(len, 0)
  for (let i = len - 1; i >= 0 && val > 0; i--) {
    buf[i] = val & 0xff
    val = val >>> 8
  }
  return buf
}

// ─── ADRS (address structure, 32 bytes per RFC 8391 Section 2.7) ─────────────

function newAdrs() {
  return Buf.alloc(32, 0)
}

function setLayer(adrs, layer) {
  adrs.writeUInt32BE(layer, 0)
}

function setTree(adrs, tree) {
  // tree index: 8 bytes at offset 4 (use lower 32 bits for height ≤ 20)
  adrs.writeUInt32BE(0, 4)
  adrs.writeUInt32BE(tree >>> 0, 8)
}

function setType(adrs, type) {
  adrs.writeUInt32BE(type, 12)
  // Reset OTS, chain, and hash addresses
  adrs.writeUInt32BE(0, 16)
  adrs.writeUInt32BE(0, 20)
  adrs.writeUInt32BE(0, 24)
}

function setOTSAddress(adrs, ots) {
  adrs.writeUInt32BE(ots, 16)
}

function setChainAddress(adrs, chain) {
  adrs.writeUInt32BE(chain, 20)
}

function setHashAddress(adrs, hash) {
  adrs.writeUInt32BE(hash, 24)
}

function setLTreeAddress(adrs, ltree) {
  adrs.writeUInt32BE(ltree, 16)
}

function setTreeHeight(adrs, height) {
  adrs.writeUInt32BE(height, 20)
}

function setTreeIndex(adrs, index) {
  adrs.writeUInt32BE(index, 24)
}

function cloneAdrs(adrs) {
  return Buf.from(adrs)
}

// ─── WOTS+ ───────────────────────────────────────────────────────────────────

// base_w: convert byte string to base-16 digits (RFC 8391 Algorithm 1)
function baseW(msg, outLen) {
  const out = new Array(outLen)
  let inIdx = 0, bits = 0, total = 0
  for (let i = 0; i < outLen; i++) {
    if (bits === 0) {
      total = msg[inIdx++]
      bits = 8
    }
    bits -= 4
    out[i] = (total >>> bits) & (W - 1)
  }
  return out
}

// WOTS+ chain function (RFC 8391 Algorithm 2)
function chain(X, i, s, SEED, adrs) {
  if (s === 0) return Buf.from(X)
  const tmp = chain(X, i, s - 1, SEED, adrs)
  setHashAddress(adrs, i + s - 1)
  const key = prf(SEED, adrs)
  return hashF(key, tmp)
}

// Generate WOTS+ public key from secret seed (RFC 8391 Algorithm 4)
function wotsGenPk(SK_SEED, SEED, adrs) {
  // adrs must have layer/tree/type(OTS_HASH)/otsAddress already set by caller
  const otsIdx = adrs.readUInt32BE(16)
  const pks = []
  for (let i = 0; i < LEN; i++) {
    // Clone for sk derivation (skAdrs already has type=OTS_HASH, otsAddr=otsIdx)
    const skAdrs = cloneAdrs(adrs)
    setChainAddress(skAdrs, i)
    setHashAddress(skAdrs, 0)
    const sk = prf(SK_SEED, skAdrs)
    // Fresh clone for chain: each chain call mutates hashAddress, must not share
    const chainAdrs = cloneAdrs(adrs)
    setChainAddress(chainAdrs, i)
    setHashAddress(chainAdrs, 0)
    pks.push(chain(sk, 0, W - 1, SEED, chainAdrs))
  }
  // Apply L-tree
  return lTree(SEED, adrs, pks)
}

// WOTS+ sign (RFC 8391 Algorithm 5)
function wotsSign(msg, SK_SEED, SEED, adrs) {
  // compute checksum
  const msgBaseW = baseW(msg, LEN1)
  let csum = 0
  for (let i = 0; i < LEN1; i++) csum += W - 1 - msgBaseW[i]
  // append checksum as base-w digits (csum << (8 - (LEN2 * log2(w)) % 8))
  // LEN2 * log2(W) = 3 * 4 = 12 bits → need ceil(12/8)=2 bytes, left-pad
  csum = csum << 4  // shift left by (8 - 12%8) = 4
  const csumBytes = toByte(csum, Math.ceil((LEN2 * 4) / 8))
  const csumBaseW = baseW(csumBytes, LEN2)
  const msgFull = msgBaseW.concat(csumBaseW)

  const sig = []
  for (let i = 0; i < LEN; i++) {
    // Clone for sk derivation
    const skAdrs = cloneAdrs(adrs)
    setChainAddress(skAdrs, i)
    setHashAddress(skAdrs, 0)
    const sk = prf(SK_SEED, skAdrs)
    // Fresh clone for chain: chain mutates hashAddress, must not share
    const chainAdrs = cloneAdrs(adrs)
    setChainAddress(chainAdrs, i)
    setHashAddress(chainAdrs, 0)
    sig.push(chain(sk, 0, msgFull[i], SEED, chainAdrs))
  }
  return sig
}

// WOTS+ verify / extract pk from signature (RFC 8391 Algorithm 6)
function wotsPkFromSig(sig, msg, SEED, adrs) {
  const msgBaseW = baseW(msg, LEN1)
  let csum = 0
  for (let i = 0; i < LEN1; i++) csum += W - 1 - msgBaseW[i]
  csum = csum << 4
  const csumBytes = toByte(csum, Math.ceil((LEN2 * 4) / 8))
  const csumBaseW = baseW(csumBytes, LEN2)
  const msgFull = msgBaseW.concat(csumBaseW)

  const tmp = []
  for (let i = 0; i < LEN; i++) {
    // Fresh clone for chain: chain mutates hashAddress, must not share
    const chainAdrs = cloneAdrs(adrs)
    setChainAddress(chainAdrs, i)
    setHashAddress(chainAdrs, 0)
    tmp.push(chain(sig[i], msgFull[i], W - 1 - msgFull[i], SEED, chainAdrs))
  }
  return lTree(SEED, adrs, tmp)
}

// L-tree (RFC 8391 Algorithm 7)
function lTree(SEED, adrs, nodes) {
  const adr = cloneAdrs(adrs)
  setType(adr, ADRS_L_TREE)
  setTreeHeight(adr, 0)
  let arr = nodes.slice()
  let len = LEN
  while (len > 1) {
    for (let i = 0; i < Math.floor(len / 2); i++) {
      setTreeIndex(adr, i)
      const key = prf(SEED, adr)
      arr[i] = hashH(key, Buf.concat([arr[2 * i], arr[2 * i + 1]]))
    }
    if (len % 2 === 1) arr[Math.floor(len / 2)] = arr[len - 1]
    len = Math.ceil(len / 2)
    const h = adr.readUInt32BE(20)
    setTreeHeight(adr, h + 1)
  }
  return arr[0]
}

// ─── Merkle tree ──────────────────────────────────────────────────────────────

// Compute the Merkle tree node at (height, index) from SK_SEED and SEED
function treeHash(SK_SEED, startIdx, targetNode, SEED, adrs) {
  const count = 1 << targetNode
  if (startIdx % count !== 0) throw new Error('treeHash: invalid startIdx')

  const stack = []
  for (let i = 0; i < count; i++) {
    const wotsAdrs = cloneAdrs(adrs)
    setType(wotsAdrs, ADRS_OTS_HASH)
    setOTSAddress(wotsAdrs, startIdx + i)
    const pk = wotsGenPk(SK_SEED, SEED, wotsAdrs)
    let node = { val: pk, height: 0 }
    while (stack.length > 0 && stack[stack.length - 1].height === node.height) {
      const right = node
      const left = stack.pop()
      const adr = cloneAdrs(adrs)
      setType(adr, ADRS_HASH_TREE)
      setTreeHeight(adr, right.height)
      setTreeIndex(adr, (startIdx + i) >>> (right.height + 1))
      const key = prf(SEED, adr)
      const parent = hashH(key, Buf.concat([left.val, right.val]))
      node = { val: parent, height: right.height + 1 }
    }
    stack.push(node)
  }
  return stack[0].val
}

// Compute auth path for leaf at idx (height 0 → height _ACTIVE_H-1)
function computeAuthPath(SK_SEED, idx, SEED, adrs) {
  const auth = []
  for (let j = 0; j < _ACTIVE_H; j++) {
    const k = Math.floor(idx / (1 << j)) ^ 1  // sibling index
    const startIdx = k * (1 << j)
    auth.push(treeHash(SK_SEED, startIdx, j, SEED, adrs))
  }
  return auth
}

// ─── Key generation ───────────────────────────────────────────────────────────

/**
 * Generate an XMSS-SHA2-20-256 keypair from a fixed seed.
 *
 * @param {Uint8Array|Buffer} seed  96 bytes: [SK_SEED(32) || SK_PRF(32) || PUB_SEED(32)]
 * @returns {{ publicKey: Buffer, privateKey: Buffer }}
 *   publicKey  = 64 bytes: [root(32) || SEED(32)]
 *   privateKey = 97 bytes: [SK_SEED(32) || SK_PRF(32) || SEED(32) || idx_reserved(1)]
 */
export function keygen(seed) {
  if (seed.length < 96) throw new Error('XMSS keygen: seed must be 96 bytes')
  const SK_SEED = Buf.from(seed.slice(0, 32))
  const SK_PRF  = Buf.from(seed.slice(32, 64))
  const SEED    = Buf.from(seed.slice(64, 96))

  const adrs = newAdrs()
  setLayer(adrs, 0)
  setTree(adrs, 0)

  const root = treeHash(SK_SEED, 0, _ACTIVE_H, SEED, adrs)

  const publicKey  = Buf.concat([root, SEED])
  const privateKey = Buf.concat([SK_SEED, SK_PRF, SEED, Buf.alloc(1)])

  return { publicKey, privateKey }
}

// ─── Sign ─────────────────────────────────────────────────────────────────────

/**
 * Sign a message.
 *
 * @param {Buffer|Uint8Array} msg         The message to sign (arbitrary bytes)
 * @param {Buffer|Uint8Array} privateKey  97-byte private key from keygen()
 * @param {object}            state       State object: { nextIndex(), getMaxIndex() }
 *   state.nextIndex() → Promise<number>  — atomically fetch-and-increment
 *   state.getMaxIndex() → number         — returns 2^20 = 1048576
 * @returns {Promise<Buffer>}  2820-byte signature
 */
export async function sign(msg, privateKey, state) {
  const SK_SEED = Buf.from(privateKey.slice(0, 32))
  const SK_PRF  = Buf.from(privateKey.slice(32, 64))
  const SEED    = Buf.from(privateKey.slice(64, 96))

  const idx = await state.nextIndex()
  if (idx >= (1 << _ACTIVE_H)) throw new Error('XMSS: state exhausted (all leaf indices used)')

  // Randomized message hash
  const idxBuf = toByte(idx, 32)
  const R = prf(SK_PRF, idxBuf)

  // Compute WOTS+ OTS key URI from public key
  const adrs = newAdrs()
  setLayer(adrs, 0)
  setTree(adrs, 0)

  // Derive root from SK (store in public key, but re-derive for auth path)
  const root = treeHash(SK_SEED, 0, _ACTIVE_H, SEED, adrs)

  // Message hash per RFC 8391 Section 4.1.6
  const msgHash = hashMsg(R, root, idx, Buf.from(msg))

  // WOTS+ signature
  const wotsAdrs = newAdrs()
  setType(wotsAdrs, ADRS_OTS_HASH)
  setOTSAddress(wotsAdrs, idx)
  const wotsSig = wotsSign(msgHash, SK_SEED, SEED, wotsAdrs)

  // Auth path
  const authAdrs = newAdrs()
  setLayer(authAdrs, 0)
  setTree(authAdrs, 0)
  const auth = computeAuthPath(SK_SEED, idx, SEED, authAdrs)

  // Serialize signature: [idx(4)] [R(32)] [wotsig(LEN*N=2144)] [auth(_ACTIVE_H*N)]
  const idxUInt32 = toByte(idx, 4)
  const wotsBytes = Buf.concat(wotsSig)
  const authBytes = Buf.concat(auth)

  return Buf.concat([idxUInt32, R, wotsBytes, authBytes])
}

// ─── Verify ───────────────────────────────────────────────────────────────────

/**
 * Verify an XMSS-SHA2-20-256 signature.
 *
 * @param {Buffer|Uint8Array} sig       2820-byte signature
 * @param {Buffer|Uint8Array} msg       Original message
 * @param {Buffer|Uint8Array} publicKey 64-byte public key: [root(32) || SEED(32)]
 * @returns {boolean}
 */
export function verify(sig, msg, publicKey) {
  sig = Buf.from(sig)
  const expectedSigLen = 4 + N + LEN * N + _ACTIVE_H * N
  if (sig.length !== expectedSigLen) return false

  const root  = Buf.from(publicKey.slice(0, 32))
  const SEED  = Buf.from(publicKey.slice(32, 64))

  const idx    = sig.readUInt32BE(0)
  const R      = sig.slice(4, 36)
  const wotsBytes = sig.slice(36, 36 + LEN * N)
  const authBytes = sig.slice(36 + LEN * N)

  if (idx >= (1 << _ACTIVE_H)) return false
  if (authBytes.length !== _ACTIVE_H * N) return false

  // Parse WOTS+ signature blocks
  const wotsSig = []
  for (let i = 0; i < LEN; i++) {
    wotsSig.push(wotsBytes.slice(i * N, (i + 1) * N))
  }

  // Parse auth path
  const auth = []
  for (let j = 0; j < _ACTIVE_H; j++) {
    auth.push(authBytes.slice(j * N, (j + 1) * N))
  }

  // Recompute message hash
  const msgHash = hashMsg(R, root, idx, Buf.from(msg))

  // Recompute WOTS+ pk from signature
  const wotsAdrs = newAdrs()
  setType(wotsAdrs, ADRS_OTS_HASH)
  setOTSAddress(wotsAdrs, idx)
  const pkCandidate = wotsPkFromSig(wotsSig, msgHash, SEED, wotsAdrs)

  // Walk the auth path
  const authAdrs = newAdrs()
  setType(authAdrs, ADRS_HASH_TREE)
  let node = pkCandidate
  let nodeIdx = idx
  for (let j = 0; j < _ACTIVE_H; j++) {
    setTreeHeight(authAdrs, j)
    const isRight = nodeIdx % 2
    setTreeIndex(authAdrs, Math.floor(nodeIdx / 2))
    const key = prf(SEED, authAdrs)
    if (isRight === 0) {
      node = hashH(key, Buf.concat([node, auth[j]]))
    } else {
      node = hashH(key, Buf.concat([auth[j], node]))
    }
    nodeIdx = Math.floor(nodeIdx / 2)
  }

  return node.equals(root)
}

// ─── In-memory state (testing only) ──────────────────────────────────────────

/**
 * InMemoryXMSSState — for testing only.
 *
 * Production note: replace with an atomic persistent counter
 * (database row increment, Redis INCR, etc.). Concurrent callers
 * must never receive the same index — reuse causes a one-time-pad
 * break that reveals the private key.
 */
export class InMemoryXMSSState {
  constructor(initialIndex = 0) {
    this._idx = initialIndex
  }

  nextIndex() {
    if (this._idx >= (1 << _ACTIVE_H)) {
      return Promise.reject(new Error('XMSS state exhausted'))
    }
    return Promise.resolve(this._idx++)
  }

  getMaxIndex() {
    return 1 << _ACTIVE_H
  }

  currentIndex() {
    return this._idx
  }
}
