Q.exports(function (Q) {

	/**
	 * Verify typed signatures.
	 *
	 * Supported formats:
	 * - "ES256"       → NIST P-256 + SHA-256 (Q-native)
	 * - "ES384"       → NIST P-384 + SHA-384 (high-assurance classical)
	 * - "EIP712"      → secp256k1 + keccak256 (Ethereum-style)
	 * - "EDDSA"       → Ed25519 (verifies against canonical bytes)
	 * - "ML-DSA-65"   → FIPS 204 post-quantum
	 * - "SLH-DSA-128S" → stateless post-quantum
	 * - "XMSS20"      → XMSS-SHA2-20-256
	 *
	 * Always returns a boolean (via promise).
	 *
	 * Optional recovery:
	 * - If options.recovered is an object, recovered signer info
	 *   will be written into it (when supported by the format).
	 *
	 * @static
	 * @method verify
	 * @param {Object} options
	 * @param {String} [options.format='ES256']
	 * @param {Object} options.domain
	 * @param {Object} options.types
	 * @param {Object} options.message
	 * @param {String|Uint8Array} options.signature
	 * @param {String} [options.address] Expected signer address (EIP712)
	 * @param {Uint8Array} [options.publicKey] Expected signer public key (ES256)
	 * @param {Object} [options.recovered] If provided, signer info is written here
	 * @return {Q.Promise} resolves to true or false
	 */
	return function Q_Crypto_verify(options) {

		return new Q.Promise(async function (resolve) {

			if (!options) {
				throw new Error("options required");
			}

			const format = options.format || "ES256";

			/* =================================================
			 * Ethereum / EIP-712
			 * ================================================= */
			if (format === "EIP712") {

				if (typeof options.primaryType !== "string") {
					throw new Error("primaryType required for eip712 verification");
				}

				try {
					// Always use our encoder for the digest —
					// single source of truth, byte-identical to PHP Q_Crypto_EIP712
					const [{ hashTypedData }, { keccak_256 }] = await Promise.all([
						import(Q.url("{{Q}}/js/crypto/eip712.js")),
						import(Q.url("{{Q}}/js/crypto/sha3.js"))
					]);

					const digest = hashTypedData(
						options.domain || {},
						options.primaryType,
						options.message,
						options.types
					);

					const secp = await import(
						Q.url("{{Q}}/js/crypto/curves/secp256k1.js")
					);

					let sigBytes = options.signature;

					if (typeof sigBytes === "string") {
						sigBytes = Q.Data.fromHex(sigBytes);
					}

					if (!(sigBytes instanceof Uint8Array)) {
						resolve(false);
						return;
					}

					// Accept 65-byte r||s||v → extract recovery id, drop v
					let recovery;
					if (sigBytes.length === 65) {
						const v = sigBytes[64];
						recovery = (v === 27 || v === 28) ? v - 27 : v;
						sigBytes = sigBytes.slice(0, 64);
					}

					if (sigBytes.length !== 64) {
						resolve(false);
						return;
					}

					const sig = secp.secp256k1.Signature.fromBytes(sigBytes, 'compact');

					// Enforce low-s (EIP-2)
					if (sig.s > secp.secp256k1.Point.Fn.ORDER / 2n) {
						resolve(false);
						return;
					}

					// Use stored recovery id if available, otherwise try both
					const recoveries = (recovery === 0 || recovery === 1)
						? [recovery]
						: [0, 1];

					let pub = null;
					for (const r of recoveries) {
						try {
							pub = sig.addRecoveryBit(r)
								.recoverPublicKey(digest)
								.toBytes(false); // uncompressed
							break;
						} catch (e) {
							// try next
						}
					}

					if (!pub) {
						resolve(false);
						return;
					}

					// prehash:false — digest is already the raw EIP-712 keccak256
					// digest; must match how sign.js signed it (see sign.js comment).
					if (!secp.secp256k1.verify(sigBytes, digest, pub, { prehash: false })) {
						resolve(false);
						return;
					}

					// Address = last 20 bytes of keccak256(pub[1:])
					const addrBytes = keccak_256(pub.slice(1)).slice(-20);
					const recoveredAddress = "0x" + [...addrBytes]
						.map(b => b.toString(16).padStart(2, "0"))
						.join("");

					if (options.recovered && typeof options.recovered === "object") {
						options.recovered.address = recoveredAddress;
					}

					if (options.address) {
						resolve(
							recoveredAddress.toLowerCase() ===
							options.address.toLowerCase()
						);
						return;
					}

					resolve(true);

				} catch (e) {
					resolve(false);
				}

				return;
			}

			/* =================================================
			 * ES256 (P-256 + SHA-256)
			 * =================================================
			 *
			 * Signatures travel as DER-encoded ECDSA (see sign.js /
			 * encoder.js), but WebCrypto's ECDSA verify only accepts raw
			 * IEEE P1363 (r(32)||s(32)) signatures — it silently returns
			 * false for DER, it doesn't throw. So decode DER to raw first.
			 * subtle.verify hashes internally, so pass raw canonical bytes.
			 */
			if (format === "ES256") {

				if (!(options.publicKey instanceof Uint8Array)) {
					throw new Error("ES256 verify requires publicKey (Uint8Array)");
				}
				if (!(options.signature instanceof Uint8Array)) {
					throw new Error("ES256 verify requires signature (Uint8Array)");
				}

				const payload = {
					domain:      options.domain || {},
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};

				// Canonical JSON — must match sign.js and PHP Q_Crypto::sign() exactly
				const canonical = Q.serialize(payload);
				const data = new TextEncoder().encode(canonical);

				try {
					const { decodeEcdsaDer } = await import(
						Q.url("{{Q}}/js/crypto/encoder.js")
					);
					const { r, s } = decodeEcdsaDer(options.signature);
					const rawSig = new Uint8Array(64);
					rawSig.set(padTo32(r), 0);
					rawSig.set(padTo32(s), 32);

					const key = await crypto.subtle.importKey(
						"raw",
						options.publicKey,
						{ name: "ECDSA", namedCurve: "P-256" },
						false,
						["verify"]
					);

					try {
						const ok = await crypto.subtle.verify(
							{ name: "ECDSA", hash: "SHA-256" },
							key,
							rawSig,
							data  // raw canonical bytes — subtle hashes once internally
						);
						resolve(ok);
					} catch (e) {
						resolve(false);
					}

					return;

				} catch (e) {
					resolve(false);
					return;
				}
			}

			/* =================================================
			 * ES384 (P-384 + SHA-384)
			 * ================================================= */
			if (format === "ES384") {

				if (!(options.publicKey instanceof Uint8Array)) {
					throw new Error("ES384 verify requires publicKey (Uint8Array)");
				}
				if (!(options.signature instanceof Uint8Array)) {
					throw new Error("ES384 verify requires signature (Uint8Array)");
				}

				const payload384 = {
					domain:      options.domain || {},
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};

				const canonical384 = Q.Data.canonicalize(payload384);
				const data384 = new TextEncoder().encode(canonical384);

				try {
					const { decodeEcdsaDer: decodeDer384 } = await import(
						Q.url("{{Q}}/js/crypto/encoder.js")
					);
					const { r: r384, s: s384 } = decodeDer384(options.signature);
					// P-384 r and s are each 48 bytes
					const rawSig384 = new Uint8Array(96);
					rawSig384.set(padToN(r384, 48), 0);
					rawSig384.set(padToN(s384, 48), 48);

					const key384 = await crypto.subtle.importKey(
						"raw",
						options.publicKey,
						{ name: "ECDSA", namedCurve: "P-384" },
						false,
						["verify"]
					);

					const ok384 = await crypto.subtle.verify(
						{ name: "ECDSA", hash: "SHA-384" },
						key384,
						rawSig384,
						data384
					);
					resolve(ok384);
				} catch (e) {
					resolve(false);
				}
				return;
			}

			/* =================================================
			 * EdDSA (Ed25519)
			 * ================================================= */
			if (format === "EDDSA") {

				if (!(options.publicKey instanceof Uint8Array)) {
					throw new Error("EDDSA verify requires publicKey (Uint8Array)");
				}

				const payload = {
					domain:      options.domain || {},
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};
				const canonical = Q.Data.canonicalize(payload);
				const data      = new TextEncoder().encode(canonical);

				try {
					let sigBytes = options.signature;
					if (typeof sigBytes === "string") {
						sigBytes = Q.Data.fromBase64(sigBytes);
					}

					// Import raw 32-byte Ed25519 public key via SPKI wrapping
					const spkiHdr = new Uint8Array([
						0x30,0x2a,0x30,0x05,0x06,0x03,0x2b,0x65,0x70,0x03,0x21,0x00
					]);
					const spkiDer = new Uint8Array(spkiHdr.length + options.publicKey.length);
					spkiDer.set(spkiHdr);
					spkiDer.set(options.publicKey, spkiHdr.length);

					const pubKey = await crypto.subtle.importKey(
						"spki", spkiDer, { name: "Ed25519" }, false, ["verify"]
					);
					const ok = await crypto.subtle.verify(
						{ name: "Ed25519" }, pubKey, sigBytes, data
					);
					resolve(ok);
				} catch (e) {
					resolve(false);
				}
				return;
			}

			/* =================================================
			 * ML-DSA-65 (FIPS 204 post-quantum)
			 * ================================================= */
			if (format === "ML-DSA-65") {

				if (!(options.publicKey instanceof Uint8Array)) {
					throw new Error("ML-DSA-65 verify requires publicKey (Uint8Array)");
				}

				const pq = await import(Q.url("{{Q}}/js/crypto/pq/ml-dsa.js"));

				const payload = {
					domain:      options.domain || {},
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};
				const canonical = Q.Data.canonicalize(payload);
				const data      = new TextEncoder().encode(canonical);

				try {
					let sigBytes = options.signature;
					if (typeof sigBytes === "string") {
						sigBytes = Q.Data.fromBase64(sigBytes);
					}
					const ok = pq.ml_dsa65.verify(sigBytes, data, options.publicKey);
					resolve(ok);
				} catch (e) {
					resolve(false);
				}
				return;
			}

			/* =================================================
			 * SLH-DSA-SHA2-128s (post-quantum)
			 * ================================================= */
			if (format === "SPHINCS128S" || /^(?:slh-dsa-128s|(?:slh-dsa|sphincs\+)-sha2-128s)$/i.test(format)) {

				if (!(options.publicKey instanceof Uint8Array)) {
					throw new Error("SLH-DSA-SHA2-128s verify requires publicKey (Uint8Array)");
				}

				const pq = await import(Q.url("{{Q}}/js/crypto/pq/slh-dsa.js"));

				const payload = {
					domain:      options.domain || {},
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};
				const canonical = Q.Data.canonicalize(payload);
				const data      = new TextEncoder().encode(canonical);

				try {
					let sigBytes = options.signature;
					if (typeof sigBytes === "string") {
						sigBytes = Q.Data.fromBase64(sigBytes);
					}
					const ok = pq.slh_dsa_sha2_128s.verify(
						new Uint8Array(sigBytes),
						new Uint8Array(data),
						new Uint8Array(options.publicKey)
					);
					resolve(ok);
				} catch (e) {
					resolve(false);
				}
				return;
			}

			/* =================================================
			 * XMSS-SHA2-20-256
			 * ================================================= */
			if (format === "XMSS20") {

				if (!(options.publicKey instanceof Uint8Array)) {
					throw new Error("XMSS20 verify requires publicKey (Uint8Array)");
				}

				const xmss = await import(Q.url("{{Q}}/js/crypto/xmss20.js"));

				const payload = {
					domain:      options.domain || {},
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};
				const canonical = Q.Data.canonicalize(payload);
				const data      = new TextEncoder().encode(canonical);

				try {
					let sigBytes = options.signature;
					if (typeof sigBytes === "string") {
						sigBytes = Q.Data.fromBase64(sigBytes);
					}
					const ok = xmss.verify(sigBytes, data, options.publicKey);
					resolve(ok);
				} catch (e) {
					resolve(false);
				}
				return;
			}

			throw new Error("Unknown signature format: " + format);
		});
	};

	// Left-pad/truncate a big-endian byte array (as decoded from DER, which
	// may carry a leading 0x00 sign-guard byte or be shorter than 32 bytes)
	// to exactly 32 bytes, as WebCrypto's raw P1363 format requires.
	function padTo32(bytes) {
		return padToN(bytes, 32);
	}

	// Left-pad/truncate a big-endian byte array to exactly `len` bytes.
	function padToN(bytes, len) {
		let n = 0n;
		for (const b of bytes) { n = (n << 8n) | BigInt(b); }
		const out = new Uint8Array(len);
		for (let i = len - 1; i >= 0; i--) { out[i] = Number(n & 0xffn); n >>= 8n; }
		return out;
	}

});