# Security Policy

## Reporting a vulnerability

Do not put details of a vulnerability in a public issue, pull request or discussion.

GitHub private vulnerability reporting is not enabled for this repository yet. Open an
[issue](https://github.com/crazy-goat/ScanMePHP/issues/new/choose) (the "Bug report" form) that
only asks for a private contact. Put no details in any field.

## Native binaries

The Composer plugin can download native code. It does so only when your `composer.json` turns it on,
and it checks each file against a SHA-256 from the installed package or from your pin. See
[Security and Supply Chain](README.md#security-and-supply-chain) for what is checked and what is not.

## Verifying release files

Releases after v0.6.0 have a keyless build provenance attestation for every binary and PIE zip
(there is no secret signing key). They have no file for macOS, and CI does not test on macOS. Check a
downloaded file with the GitHub CLI:

```bash
gh attestation verify <file> --repo crazy-goat/ScanMePHP \
    --signer-workflow crazy-goat/ScanMePHP/.github/workflows/release-build.yml
```

The Composer plugin does not need it: it verifies each download against the SHA-256 in
`checksums.json` of the installed package, or against your pin.
