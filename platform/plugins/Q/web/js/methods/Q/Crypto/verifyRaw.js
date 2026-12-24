Q.exports(function (Q) {

	/**
	 * Verify a signature on raw bytes.
	 *
	 * This is the lowest-level verification primitive. Both Q.Crypto.verify()
	 * (typed messages) and Q.Crypto.OpenClaim.verify() (OCP claims)
	 * can delegate here for the actual cryptographic verification.
	 *
	 * Supported formats: ES256, ES384, EDDSA, ML-DSA-65, SLH-DSA-128S, XMSS20.
	 *
	 * @static
	 * @method verifyRaw
	 *
	 * @param {Object}     options
	 * @param {Uint8Array} options.data       Raw bytes that were signed
	 * @param {Uint8Array} options.signature  Raw signature bytes
	 * @param {Uint8Array} options.publicKey  Raw public key bytes
	 * @param {String}     options.format     Signing format
	 *
	 * @return {Q.Promise<Boolean>}
	 */
	return function Q_Crypto_verifyRaw(options) {

		return new Q.Promise(async function (resolve) {

			try {

				if (!options || !(options.data instanceof Uint8Array)) {
					throw new Error("data must be Uint8Array");
				}

				const format = options.format || "ES256";
				const data   = options.data;
				const sig    = options.signature;
				const pk     = options.publicKey;

				/* ── ES256 (P-256) ── */
				if (format === "ES256") {
					const digestBytes = await Q.Data.digest("SHA-256", data);
					// raw r||s (64 bytes) → WebCrypto verify
					const key = await crypto.subtle.importKey(
						"raw", pk,
						{ name: "ECDSA", namedCurve: "P-256" },
						false, ["verify"]
					);
					// WebCrypto hashes internally with { hash: "SHA-256" },
					// but we already have the digest; pass raw data and let it hash
					const ok = await crypto.subtle.verify(
						{ name: "ECDSA", hash: "SHA-256" },
						key, sig, data
					);
					resolve(ok);
					return;
				}

				/* ── ES384 (P-384) ── */
				if (format === "ES384") {
					const key384 = await crypto.subtle.importKey(
						"raw", pk,
						{ name: "ECDSA", namedCurve: "P-384" },
						false, ["verify"]
					);
					const ok384 = await crypto.subtle.verify(
						{ name: "ECDSA", hash: "SHA-384" },
						key384, sig, data
					);
					resolve(ok384);
					return;
				}

				/* ── EdDSA (Ed25519) ── */
				if (format === "EDDSA") {
					const spkiHdr = new Uint8Array([
						0x30,0x2a,0x30,0x05,0x06,0x03,0x2b,0x65,0x70,0x03,0x21,0x00
					]);
					const spkiDer = new Uint8Array(spkiHdr.length + pk.length);
					spkiDer.set(spkiHdr);
					spkiDer.set(pk, spkiHdr.length);

					const pubKey = await crypto.subtle.importKey(
						"spki", spkiDer, { name: "Ed25519" }, false, ["verify"]
					);
					const ok = await crypto.subtle.verify(
						{ name: "Ed25519" }, pubKey, sig, data
					);
					resolve(ok);
					return;
				}

				/* ── ML-DSA-65 ── */
				if (format === "ML-DSA-65") {
					const pq = await import(Q.url("{{Q}}/js/crypto/pq/ml-dsa.js"));
					resolve(pq.ml_dsa65.verify(sig, data, pk));
					return;
				}

				/* ── SLH-DSA-SHA2-128s ── */
				if (format === "SPHINCS128S" || /^(?:slh-dsa-128s|(?:slh-dsa|sphincs\+)-sha2-128s)$/i.test(format)) {
					const pq = await import(Q.url("{{Q}}/js/crypto/pq/slh-dsa.js"));
					resolve(pq.slh_dsa_sha2_128s.verify(
						new Uint8Array(sig),
						new Uint8Array(data),
						new Uint8Array(pk)
					));
					return;
				}

				/* ── XMSS-SHA2-20-256 ── */
				if (format === "XMSS20") {
					const xmss = await import(Q.url("{{Q}}/js/crypto/xmss20.js"));
					resolve(xmss.verify(sig, data, pk));
					return;
				}

				throw new Error("verifyRaw: unsupported format " + format);

			} catch (e) {
				resolve(false);
			}
		});
	};

});
