#!/usr/bin/env node
/**
 * sphincs-helper.js — SLH-DSA-SHA2-128s helper for PHP subprocess calls.
 *
 * PHP Q_Crypto_OpenClaim::_sphincsNodeOp() pipes JSON to stdin and reads JSON from stdout.
 * Input:  { op: 'keygen'|'sign'|'verify', ...args }
 * Output: { publicKey, secretKey } | { sig } | { ok }
 *
 * Args are base64-encoded binary.
 */

// @noble/post-quantum is in platform/node_modules (see platform/package.json).
// Resolve from the script's directory upward to find the installed package.
import { createRequire } from 'node:module'
import { fileURLToPath } from 'node:url'
import { dirname, join } from 'node:path'
const _require = createRequire(import.meta.url)
const _pqPath  = _require.resolve('@noble/post-quantum/slh-dsa.js')
const { slh_dsa_sha2_128s } = await import(_pqPath)

function fromB64(s) {
  return new Uint8Array(Buffer.from(s, 'base64'))
}

function toB64(bytes) {
  return Buffer.from(bytes).toString('base64')
}

let input = ''
process.stdin.setEncoding('utf8')
process.stdin.on('data', chunk => { input += chunk })
process.stdin.on('end', () => {
  try {
    const req = JSON.parse(input)
    let result

    switch (req.op) {
      case 'keygen': {
        const seed = fromB64(req.seed)
        const kp = slh_dsa_sha2_128s.keygen(seed)
        result = {
          publicKey: toB64(kp.publicKey),
          secretKey: toB64(kp.secretKey)
        }
        break
      }
      case 'sign': {
        const msg = fromB64(req.msg)
        const sk  = fromB64(req.sk)
        const sig = slh_dsa_sha2_128s.sign(msg, sk)
        result = { sig: toB64(sig) }
        break
      }
      case 'verify': {
        const sig = fromB64(req.sig)
        const msg = fromB64(req.msg)
        const pk  = fromB64(req.pk)
        let ok = false
        try {
          ok = slh_dsa_sha2_128s.verify(sig, msg, pk)
        } catch {}
        result = { ok }
        break
      }
      default:
        process.stderr.write('Unknown op: ' + req.op + '\n')
        process.exit(1)
    }

    process.stdout.write(JSON.stringify(result))
    process.exit(0)
  } catch (e) {
    process.stderr.write('sphincs-helper error: ' + e.message + '\n')
    process.exit(1)
  }
})
