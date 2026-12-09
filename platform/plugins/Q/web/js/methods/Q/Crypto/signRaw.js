Q.exports(function (Q) {

	/**
	 * Sign raw bytes with the given format and secret.
	 *
	 * This is the lowest-level signing primitive. Both Q.Crypto.sign()
	 * (typed messages) and Q.Crypto.OpenClaim.sign() (OCP claims)
	 * delegate here for the actual cryptographic signing.
	 *
	 * Supported formats: ES256, ES384, EDDSA, ML-DSA-65, SLH-DSA-128S, XMSS20.
	 * EIP712 is NOT supported here (it requires typed-data encoding);
	 * use Q.Crypto.sign() for EIP712.
	 *
	 * @static
	 * @method signRaw
	 *
	 * @param {Object}     options
	 * @param {Uint8Array} options.data     Raw bytes to sign
	 * @param {Uint8Array} options.secret   Raw binary secret
	 * @param {String}     options.format   Signing format
	 * @param {Object}     [options.xmssState] Required for XMSS20
	 *
	 * @return {Q.Promise<Object>} { signature: Uint8Array, publicKey: Uint8Array, format: string }
	 */
	return function Q_Crypto_signRaw(options) {

		return new Q.Promise(async function (resolve, reject) {

			try {

				if (!options || !(options.data instanceof Uint8Array)) {
					throw new Error("data must be Uint8Array");
				}
				if (!(options.secret instanceof Uint8Array)) {
					throw new Error("secret must be Uint8Array");
				}

				const format = options.format || "ES256";
				const data   = options.data;

				const kp = await Q.Crypto.internalKeypair({
					secret: options.secret,
					format: format
				});

				/* ── ES256 (P-256) ── */
				if (format === "ES256") {
					const noble = await import(Q.url("{{Q}}/js/crypto/curves/nist.js"));
					const digestBytes = await Q.Data.digest("SHA-256", data);
					const sigBytes = noble.p256.sign(digestBytes, kp.privateKey, { prehash: false });
					resolve({
						signature: new Uint8Array(sigBytes.slice(0, 64)),
						publicKey: kp.publicKey,
						format:    "p256"
					});
					return;
				}

				/* ── ES384 (P-384) ── */
				if (format === "ES384") {
					const noble384 = await import(Q.url("{{Q}}/js/crypto/curves/nist.js"));
					const digest384 = new Uint8Array(
						await crypto.subtle.digest("SHA-384", data)
					);
					const sig384 = noble384.p384.sign(digest384, kp.privateKey, { prehash: false });
					resolve({
						signature: new Uint8Array(sig384.slice(0, 96)),
						publicKey: kp.publicKey,
						format:    "p384"
					});
					return;
				}

				/* ── EdDSA (Ed25519) ── */
				if (format === "EDDSA") {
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
						{ name: "Ed25519" }, privCryptoKey, data
					);
					resolve({
						signature: new Uint8Array(sigBuf),
						publicKey: kp.publicKey,
						format:    "eddsa"
					});
					return;
				}

				/* ── ML-DSA-65 ── */
				if (format === "ML-DSA-65") {
					const pq = await import(Q.url("{{Q}}/js/crypto/pq/ml-dsa.js"));
					const sigRaw = pq.ml_dsa65.sign(data, kp.privateKey);
					resolve({
						signature: new Uint8Array(sigRaw),
						publicKey: kp.publicKey,
						format:    "ml-dsa-65"
					});
					return;
				}

				/* ── SLH-DSA-SHA2-128s ── */
				if (format === "SPHINCS128S" || /^(?:slh-dsa-128s|(?:slh-dsa|sphincs\+)-sha2-128s)$/i.test(format)) {
					const pq = await import(Q.url("{{Q}}/js/crypto/pq/slh-dsa.js"));
					const sigRaw = pq.slh_dsa_sha2_128s.sign(
						new Uint8Array(data), new Uint8Array(kp.privateKey)
					);
					resolve({
						signature: new Uint8Array(sigRaw),
						publicKey: kp.publicKey,
						format:    "sphincs128s"
					});
					return;
				}

				/* ── XMSS-SHA2-20-256 ── */
				if (format === "XMSS20") {
					const xmss = await import(Q.url("{{Q}}/js/crypto/xmss20.js"));
					if (!options.xmssState) {
						throw new Error("XMSS20 signRaw requires options.xmssState");
					}
					const sigBuf = await xmss.sign(data, kp.privateKey, options.xmssState);
					resolve({
						signature: sigBuf instanceof Uint8Array ? sigBuf : new Uint8Array(sigBuf),
						publicKey: kp.publicKey,
						format:    "xmss20"
					});
					return;
				}

				throw new Error("signRaw: unsupported format " + format + " (use Q.Crypto.sign for EIP712)");

			} catch (e) {
				reject(e);
			}
		});
	};

});
