Q.exports(function (Q) {

	/**
	 * Sign a typed message using a deterministically derived keypair.
	 *
	 * This is the JS counterpart of Q_Crypto::sign() in PHP.
	 * It performs protocol-level typed signing (not raw message signing).
	 *
	 * Supported formats:
	 * - "ES256"      → NIST P-256 + SHA-256 (Q-native)
	 * - "ES384"      → NIST P-384 + SHA-384 (high-assurance classical)
	 * - "EIP712"     → secp256k1 + keccak256 (Ethereum-style, full EIP-712 encoding)
	 * - "EDDSA"      → Ed25519 (signs canonical bytes directly)
	 * - "ML-DSA-65"  → FIPS 204 post-quantum (signs canonical bytes directly)
	 * - "SLH-DSA-128S" → stateless post-quantum (signs canonical bytes directly)
	 * - "XMSS20"     → XMSS-SHA2-20-256 (stateful, signs canonical bytes directly)
	 *
	 * SECURITY PROPERTIES:
	 * - Secret is never stored
	 * - Keypair derivation is deterministic
	 * - Exactly one hash + one signature
	 * - Output is a verifiable proof object
	 *
	 * @static
	 * @method sign
	 *
	 * @param {Object}     options
	 * @param {Uint8Array} options.secret      Raw binary secret material.
	 * @param {Object}     options.message     Typed message payload.
	 * @param {Object}     options.types       Type definitions (EIP-712 style).
	 * @param {String}     options.primaryType Root type name.
	 * @param {Object}     [options.domain={}] Domain separator fields.
	 * @param {String}     [options.format="ES256"] "ES256" or "EIP712".
	 *
	 * @return {Q.Promise<Object>} Resolves to an object with the following properties:
	 *
	 *   format       {String}     Resolved format: "eip712" or "es256".
	 *   curve        {String}     Elliptic curve: "secp256k1" or "p256".
	 *   hashAlg      {String}     Hash algorithm: "keccak256" or "sha256".
	 *   domain       {Object}     Domain separator used.
	 *   primaryType  {String}     Root type name.
	 *   digest       {String}     Hex-encoded message digest.
	 *   signature    {Uint8Array} Raw signature bytes.
	 *                             EIP712: 65 bytes r||s||v (v = 27 + recovery).
	 *                             ES256:  DER-encoded ECDSA signature.
	 *   signatureHex {String}     Hex-encoded signature (no 0x prefix).
	 *   publicKey    {Uint8Array} Raw uncompressed public key (65 bytes).
	 *
	 *   EIP712 only:
	 *   address      {String}     Ethereum address of signer ("0x...").
	 */
	return function Q_Crypto_sign(options) {

		return new Q.Promise(async function (resolve, reject) {

			try {

				if (!options || !(options.secret instanceof Uint8Array)) {
					throw new Error("secret must be Uint8Array");
				}
				if (!options.message || typeof options.message !== "object") {
					throw new Error("message required");
				}
				if (!options.types || typeof options.types !== "object") {
					throw new Error("types required");
				}
				if (typeof options.primaryType !== "string") {
					throw new Error("primaryType required");
				}

				const domain = options.domain || {};
				const format = options.format || "ES256";

				// -------------------------------------------------
				// Derive keypair ONCE
				// -------------------------------------------------
				const kp = await Q.Crypto.internalKeypair({
					secret: options.secret,
					format: format
				});

				/* =================================================
				 * EIP712 (secp256k1 + keccak256)
				 * ================================================= */
				if (format === "EIP712") {

					const [{ hashTypedData }, secp] = await Promise.all([
						import(Q.url("{{Q}}/js/crypto/eip712.js")),
						import(Q.url("{{Q}}/js/crypto/curves/secp256k1.js"))
					]);

					// Single source of truth for EIP-712 digest —
					// byte-identical to Q_Crypto_EIP712::hashTypedData() in PHP
					const digestBytes = hashTypedData(
						domain,
						options.primaryType,
						options.message,
						options.types
					);

					// format: 'recovered' returns recovery-byte || r(32) || s(32),
					// already low-S by default (defaultSigOpts.lowS is true).
					// prehash:false — digestBytes is already the EIP-712 keccak256
					// digest; noble's default (prehash:true) would hash it again
					// with sha256, breaking compatibility with ecrecover/PHP.
					const recoveredBytes = secp.secp256k1.sign(digestBytes, kp.privateKey, {
						format: 'recovered',
						prehash: false
					});
					const recovery = recoveredBytes[0];
					const compact  = recoveredBytes.slice(1);

					// Ethereum-style: r||s||v  (v = 27 + recovery)
					const signature = new Uint8Array(65);
					signature.set(compact, 0);
					signature[64] = 27 + recovery;

					resolve({
						format:       "eip712",
						curve:        "secp256k1",
						hashAlg:      "keccak256",
						domain:       domain,
						primaryType:  options.primaryType,
						digest:       Q.Data.toHex(digestBytes),
						signature:    signature,
						signatureHex: Q.Data.toHex(signature),
						publicKey:    kp.publicKey,
						address:      kp.address
					});

					return;
				}

				/* =================================================
				 * ES256 (P-256 + SHA-256)
				 * ================================================= */

				if (format === "ES256") {
				// Canonical JSON payload — must match Q_Crypto::sign() in PHP exactly.
				// Q.Data.canonicalize() (RFC 8785 / JCS, byte-identical across
				// browser/Node/PHP) is the only function in this codebase that
				// actually does that. Q.serialize() was used here previously —
				// despite the name, it builds a URL query string
				// (Q.queryString(...).replace(...)), completely unrelated to
				// JSON canonicalization, so every ES256 signature ever
				// produced here was computed over the wrong bytes and could
				// never match a correct verifier's recomputed digest.
				// Confirmed live: a statement signed this way failed
				// Q.Crypto.verify() even though the parent/secretHash fields
				// (hashed directly, no serialize() involved) matched exactly.
				const payload = {
					domain:      domain,
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};

				const canonical   = Q.Data.canonicalize(payload);
				const msgBytes    = new TextEncoder().encode(canonical);
				const digestBytes = await Q.Data.digest("SHA-256", msgBytes);

				const noble = await import(
					Q.url("{{Q}}/js/crypto/curves/nist.js")
				);
				const { encodeEcdsaDer } = await import(
					Q.url("{{Q}}/js/crypto/encoder.js")
				);

				// Default format is 'compact' (r(32)||s(32)), already low-S
				// by default (defaultSigOpts.lowS is true) — no separate
				// normalize step needed. prehash:false because digestBytes is
				// already SHA-256(canonical) — noble's default (prehash:true)
				// would hash it a second time, which would never verify
				// against verify.js's WebCrypto path (which hashes once).
				const sigBytes = noble.p256.sign(digestBytes, kp.privateKey, {
					prehash: false
				});

				const signatureDer = encodeEcdsaDer(
					sigBytes.slice(0, 32),
					sigBytes.slice(32, 64)
				);

				resolve({
					format:       "es256",
					curve:        "p256",
					hashAlg:      "sha256",
					domain:       domain,
					primaryType:  options.primaryType,
					digest:       Q.Data.toHex(digestBytes),
					signature:    signatureDer,
					signatureHex: Q.Data.toHex(signatureDer),
					publicKey:    kp.publicKey
				});

				return;
			}

			/* =================================================
			 * ES384 (P-384 + SHA-384)
			 * ================================================= */
			if (format === "ES384") {

				const payload384 = {
					domain:      domain,
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};

				const canonical384   = Q.Data.canonicalize(payload384);
				const msgBytes384    = new TextEncoder().encode(canonical384);
				const digestBytes384 = new Uint8Array(
					await crypto.subtle.digest("SHA-384", msgBytes384)
				);

				const noble384 = await import(
					Q.url("{{Q}}/js/crypto/curves/nist.js")
				);
				const { encodeEcdsaDer: encodeDer384 } = await import(
					Q.url("{{Q}}/js/crypto/encoder.js")
				);

				const sigBytes384 = noble384.p384.sign(digestBytes384, kp.privateKey, {
					prehash: false
				});

				// P-384 r and s are each 48 bytes
				const signatureDer384 = encodeDer384(
					sigBytes384.slice(0, 48),
					sigBytes384.slice(48, 96)
				);

				resolve({
					format:       "es384",
					curve:        "p384",
					hashAlg:      "sha384",
					domain:       domain,
					primaryType:  options.primaryType,
					digest:       Q.Data.toHex(digestBytes384),
					signature:    signatureDer384,
					signatureHex: Q.Data.toHex(signatureDer384),
					publicKey:    kp.publicKey
				});

				return;
			}

			/* =================================================
			 * EdDSA (Ed25519 — signs canonical bytes directly)
			 * ================================================= */
			if (format === "EDDSA") {

				const payload = {
					domain:      domain,
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};
				const canonical  = Q.Data.canonicalize(payload);
				const canonBytes = new TextEncoder().encode(canonical);

				// Import 32-byte seed as PKCS8 DER Ed25519 private key
				const pkcs8Hdr = new Uint8Array([
					0x30,0x2e,0x02,0x01,0x00,0x30,0x05,0x06,0x03,0x2b,0x65,0x70,
					0x04,0x22,0x04,0x20
				]);
				const pkcs8Der = new Uint8Array(pkcs8Hdr.length + kp.privateKey.length);
				pkcs8Der.set(pkcs8Hdr);
				pkcs8Der.set(kp.privateKey, pkcs8Hdr.length);

				const privCryptoKey = await crypto.subtle.importKey(
					"pkcs8", pkcs8Der, { name: "Ed25519" }, false, ["sign"]
				);
				const sigBuf = await crypto.subtle.sign(
					{ name: "Ed25519" }, privCryptoKey, canonBytes
				);
				const signature = new Uint8Array(sigBuf);

				resolve({
					format:       "eddsa",
					hashAlg:      "sha512",
					domain:       domain,
					primaryType:  options.primaryType,
					digest:       Q.Data.toHex(await Q.Data.digest("SHA-256", canonBytes)),
					signature:    signature,
					signatureHex: Q.Data.toHex(signature),
					publicKey:    kp.publicKey
				});

				return;
			}

			/* =================================================
			 * ML-DSA-65 (FIPS 204 post-quantum)
			 * ================================================= */
			if (format === "ML-DSA-65") {

				const pq = await import(Q.url("{{Q}}/js/crypto/pq/ml-dsa.js"));

				const payload = {
					domain:      domain,
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};
				const canonical  = Q.Data.canonicalize(payload);
				const canonBytes = new TextEncoder().encode(canonical);

				// ML-DSA signs canonical bytes directly (FIPS 204 hashes internally)
				const sigRaw = pq.ml_dsa65.sign(canonBytes, kp.privateKey);

				resolve({
					format:       "ml-dsa-65",
					hashAlg:      "sha256",
					domain:       domain,
					primaryType:  options.primaryType,
					digest:       Q.Data.toHex(await Q.Data.digest("SHA-256", canonBytes)),
					signature:    sigRaw,
					signatureHex: Q.Data.toHex(sigRaw),
					publicKey:    kp.publicKey
				});

				return;
			}

			/* =================================================
			 * SLH-DSA-SHA2-128s (post-quantum, stateless)
			 * ================================================= */
			if (format === "SPHINCS128S" || /^(?:slh-dsa-128s|(?:slh-dsa|sphincs\+)-sha2-128s)$/i.test(format)) {

				const pq = await import(Q.url("{{Q}}/js/crypto/pq/slh-dsa.js"));

				const payload = {
					domain:      domain,
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};
				const canonical  = Q.Data.canonicalize(payload);
				const canonBytes = new TextEncoder().encode(canonical);

				const sigRaw = pq.slh_dsa_sha2_128s.sign(
					new Uint8Array(canonBytes), new Uint8Array(kp.privateKey)
				);

				resolve({
					format:       "sphincs128s",
					hashAlg:      "sha256",
					domain:       domain,
					primaryType:  options.primaryType,
					digest:       Q.Data.toHex(await Q.Data.digest("SHA-256", canonBytes)),
					signature:    new Uint8Array(sigRaw),
					signatureHex: Q.Data.toHex(new Uint8Array(sigRaw)),
					publicKey:    kp.publicKey
				});

				return;
			}

			/* =================================================
			 * XMSS-SHA2-20-256 (post-quantum, stateful)
			 * ================================================= */
			if (format === "XMSS20") {

				const xmss = await import(Q.url("{{Q}}/js/crypto/xmss20.js"));

				const payload = {
					domain:      domain,
					primaryType: options.primaryType,
					types:       options.types,
					message:     options.message
				};
				const canonical  = Q.Data.canonicalize(payload);
				const canonBytes = new TextEncoder().encode(canonical);

				if (!options.xmssState) {
					throw new Error("XMSS20 signing requires options.xmssState");
				}

				const sigBuf = await xmss.sign(
					canonBytes, kp.privateKey, options.xmssState
				);
				const signature = sigBuf instanceof Uint8Array ? sigBuf : new Uint8Array(sigBuf);

				resolve({
					format:       "xmss20",
					hashAlg:      "sha256",
					domain:       domain,
					primaryType:  options.primaryType,
					digest:       Q.Data.toHex(await Q.Data.digest("SHA-256", canonBytes)),
					signature:    signature,
					signatureHex: Q.Data.toHex(signature),
					publicKey:    kp.publicKey
				});

				return;
			}

				throw new Error("Unsupported signing format: " + format);

			} catch (e) {
				reject(e);
			}
		});
	};

});