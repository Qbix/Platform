Q.exports(function (Q) {

	/**
	 * Deterministically derive a signing keypair from a secret.
	 *
	 * SECURITY INVARIANTS:
	 * - This is the ONLY place secrets become private keys
	 * - No randomness
	 * - No storage
	 * - Deterministic & reproducible
	 *
	 * Supported formats:
	 * - "eip712" → secp256k1 (noble-curves). Public key and Ethereum
	 *              address derived entirely from noble, no ethers dependency.
	 * - "es256"  → NIST P-256 (noble-curves).
	 *
	 * Derivation method:
	 * - eip712: seed = keccak256("q.crypto.k256.private-key" || secret),
	 *           scalar = seed mod curveOrder.
	 * - es256:  scalar = HKDF-SHA256(secret, "q.crypto.p256.private-key")
	 *           via Q.Data.derive().
	 *
	 * @static
	 * @method internalKeypair
	 *
	 * @param {Object}     options
	 * @param {Uint8Array} options.secret          Raw secret material (32 bytes recommended).
	 * @param {String}     [options.format="es256"] Signing format: "eip712" or "es256".
	 *
	 * @return {Q.Promise<Object>} Resolves to an object with the following properties:
	 *
	 *   format     {String}     Normalized format: "eip712" or "es256".
	 *   curve      {String}     Curve name: "secp256k1" or "p256".
	 *   hashAlg    {String}     Hash algorithm: "keccak256" or "sha256".
	 *   privateKey {Uint8Array} Raw private key scalar (32 bytes).
	 *                           Never log, store, or transmit this value.
	 *   publicKey  {Uint8Array} Raw uncompressed public key (65 bytes): 0x04 || X || Y.
	 *
	 *   The following property is only present for "eip712":
	 *   address    {String}     Ethereum address: lowercase "0x" + last 20 bytes of
	 *                           keccak256(publicKey[1..64]). Suitable for use
	 *                           as an EVM signer identity.
	 *
	 * @throws {Error} If secret is missing or not a Uint8Array.
	 * @throws {Error} If format is unsupported.
	 * @throws {Error} If derived private key scalar is zero (astronomically unlikely).
	 */
	return function Q_Crypto_internalKeypair(options) {

		return new Q.Promise(async function (resolve, reject) {

			try {

				if (!options || !(options.secret instanceof Uint8Array)) {
					throw new Error("secret must be Uint8Array");
				}

				const secret = options.secret;
				const format = options.format || "ES256";

				// -------------------------------------------------
				// EIP-712 / secp256k1 (noble-curves, no ethers)
				// -------------------------------------------------
				if (format === "EIP712") {

					const [{ keccak_256 }, secp] = await Promise.all([
						import(Q.url("{{Q}}/js/crypto/sha3.js")),
						import(Q.url("{{Q}}/js/crypto/curves/secp256k1.js"))
					]);

					// Domain-separated deterministic seed:
					// keccak256("q.crypto.k256.private-key" || secret)
					const info     = new TextEncoder().encode("q.crypto.k256.private-key");
					const material = new Uint8Array(info.length + secret.length);
					material.set(info, 0);
					material.set(secret, info.length);

					const digest = keccak_256(material); // Uint8Array(32)

					// Reduce mod curve order — matches PHP implementation
					const n = secp.secp256k1.Point.Fn.ORDER;
					const k = bytesToBigInt(digest) % n;

					if (k === 0n) {
						throw new Error("Derived invalid secp256k1 scalar");
					}

					// Private key as Uint8Array(32)
					const privateKey = bigIntToBytes32(k);

					// Uncompressed public key: 0x04 || X(32) || Y(32)
					const publicKey = secp.secp256k1.getPublicKey(privateKey, false);

					// Ethereum address: "0x" + last 20 bytes of keccak256(pubkey[1..])
					const pubKeyBody  = publicKey.slice(1); // drop 0x04 prefix
					const addrHash    = keccak_256(pubKeyBody); // Uint8Array(32)
					const address     = "0x" + Q.Data.toHex(addrHash.slice(12)); // last 20 bytes

					resolve({
						format:     "eip712",
						curve:      "secp256k1",
						hashAlg:    "keccak256",
						privateKey: privateKey, // Uint8Array(32)
						publicKey:  publicKey,  // Uint8Array(65)
						address:    address     // "0x..." lowercase
					});

					return;
				}

				// -------------------------------------------------
				// es256 / P-256 (noble-curves)
				// -------------------------------------------------
				if (format === "ES256") {

					const noble = await import(
						Q.url("{{Q}}/js/crypto/curves/nist.js")
					);

					// Deterministic scalar via HKDF-SHA256
					const privateKey = await Q.Data.derive(
						secret,
						"q.crypto.p256.private-key",
						{ size: 32 }
					); // Uint8Array(32)

					// Uncompressed public key: 0x04 || X(32) || Y(32)
					const publicKey = noble.p256.getPublicKey(privateKey, false);

					resolve({
						format:     "es256",
						curve:      "p256",
						hashAlg:    "sha256",
						privateKey: privateKey, // Uint8Array(32)
						publicKey:  publicKey   // Uint8Array(65)
					});

					return;
				}

				// -------------------------------------------------
				// ES384 / P-384
				// -------------------------------------------------
				if (format === "ES384") {

					const noble = await import(
						Q.url("{{Q}}/js/crypto/curves/nist.js")
					);

					// Deterministic scalar via HKDF-SHA256
					const privateKey = await Q.Data.derive(
						secret,
						"q.crypto.p384.private-key",
						{ size: 48 }
					); // Uint8Array(48)

					// Uncompressed public key: 0x04 || X(48) || Y(48)
					const publicKey = noble.p384.getPublicKey(privateKey, false);

					resolve({
						format:     "es384",
						curve:      "p384",
						hashAlg:    "sha384",
						privateKey: privateKey, // Uint8Array(48)
						publicKey:  publicKey   // Uint8Array(97)
					});

					return;
				}

				// -------------------------------------------------
				// ML-DSA-65 / FIPS 204 (post-quantum)
				// -------------------------------------------------
				if (format === "ML-DSA-65") {

					const pq = await import(
						Q.url("{{Q}}/js/crypto/pq/ml-dsa.js")
					);

					// Deterministic seed via HKDF-SHA256
					const seed = await Q.Data.derive(
						secret,
						"q.crypto.ml-dsa-65.private-key",
						{ size: 32 }
					); // Uint8Array(32)

					const kp = pq.ml_dsa65.keygen(seed);

					resolve({
						format:     "ml-dsa-65",
						hashAlg:    "sha256",
						privateKey: kp.secretKey,  // Uint8Array(4032)
						publicKey:  kp.publicKey   // Uint8Array(1952)
					});

					return;
				}

				// -------------------------------------------------
				// EdDSA / Ed25519
				// -------------------------------------------------
				if (format === "EDDSA") {

					// HKDF-SHA256(secret, "q.crypto.eddsa.private-key") → 32-byte seed
					const seed = await Q.Data.derive(
						secret,
						"q.crypto.eddsa.private-key",
						{ size: 32 }
					);

					// Derive public key via SubtleCrypto Ed25519
					const rawKey = await crypto.subtle.importKey(
						"raw",
						seed,
						{ name: "Ed25519" },
						false,
						["sign"]
					);

					// Export SPKI to get the public key — Ed25519 SPKI is 44 bytes,
					// raw public key is the last 32 bytes.
					// But we need a CryptoKeyPair to get the public key from a private seed.
					// Instead, generate via sign-then-extract: use a workaround.
					// Correct path: generateKey with a fixed seed isn't possible in SubtleCrypto;
					// import "pkcs8" with the DER-wrapped seed to get a CryptoKey, then
					// derive the public key from it.

					// RFC 8410 PKCS#8 DER for Ed25519 private seed:
					// 302e 020100 300506032b657004220420 <32 bytes seed>
					const pkcs8Hdr = new Uint8Array([
						0x30,0x2e,0x02,0x01,0x00,0x30,0x05,0x06,0x03,0x2b,0x65,0x70,
						0x04,0x22,0x04,0x20
					]);
					const pkcs8Der = new Uint8Array(pkcs8Hdr.length + seed.length);
					pkcs8Der.set(pkcs8Hdr);
					pkcs8Der.set(seed, pkcs8Hdr.length);

					const privCryptoKey = await crypto.subtle.importKey(
						"pkcs8",
						pkcs8Der,
						{ name: "Ed25519" },
						true,
						["sign"]
					);

					// Get public key via JSON Web Key export — jwk.x is base64url raw 32-byte pubkey
					const jwk = await crypto.subtle.exportKey("jwk", privCryptoKey);
					const rawPub = Q.Data.fromBase64(
						jwk.x.replace(/-/g, "+").replace(/_/g, "/")
					);

					resolve({
						format:     "eddsa",
						hashAlg:    "sha512",
						privateKey: seed,    // Uint8Array(32) — seed
						publicKey:  rawPub   // Uint8Array(32) — raw Ed25519 public key
					});

					return;
				}

				// -------------------------------------------------
				// SLH-DSA-SHA2-128s
				// -------------------------------------------------
				if (format === "SPHINCS128S" || /^(?:slh-dsa-128s|(?:slh-dsa|sphincs\+)-sha2-128s)$/i.test(format)) {

					const pq = await import(
						Q.url("{{Q}}/js/crypto/pq/slh-dsa.js")
					);

					// HKDF-SHA256(secret, "q.crypto.sphincs128s.private-key") → 48-byte seed
					const seed = await Q.Data.derive(
						secret,
						"q.crypto.sphincs128s.private-key",
						{ size: 48 }
					);

					const kp = pq.slh_dsa_sha2_128s.keygen(seed);

					resolve({
						format:     "sphincs128s",
						hashAlg:    "sha256",
						privateKey: kp.secretKey,  // Uint8Array(64) — SK‖PK
						publicKey:  kp.publicKey   // Uint8Array(32)
					});

					return;
				}

				// -------------------------------------------------
				// XMSS-SHA2-20-256
				// -------------------------------------------------
				if (format === "XMSS20") {

					const xmss = await import(
						Q.url("{{Q}}/js/crypto/xmss20.js")
					);

					// HKDF-SHA256(secret, "q.crypto.xmss20.private-key") → 96-byte seed
					const seed = await Q.Data.derive(
						secret,
						"q.crypto.xmss20.private-key",
						{ size: 96 }
					);

					const kp = xmss.keygen(seed);

					resolve({
						format:     "xmss20",
						hashAlg:    "sha256",
						privateKey: kp.privateKey,  // Uint8Array(97)
						publicKey:  kp.publicKey    // Uint8Array(64)
					});

					return;
				}

				throw new Error("Unsupported format: " + format);

			} catch (e) {
				reject(e);
			}
		});
	};

	// -------------------------------------------------
	// Module-private helpers
	// -------------------------------------------------

	function bytesToBigInt(bytes) {
		let result = 0n;
		for (let i = 0; i < bytes.length; i++) {
			result = (result << 8n) | BigInt(bytes[i]);
		}
		return result;
	}

	function bigIntToBytes32(n) {
		const hex = n.toString(16).padStart(64, "0");
		const out = new Uint8Array(32);
		for (let i = 0; i < 32; i++) {
			out[i] = parseInt(hex.slice(i * 2, i * 2 + 2), 16);
		}
		return out;
	}

});