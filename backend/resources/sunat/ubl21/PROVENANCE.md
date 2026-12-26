# SUNAT UBL 2.1 Invoice schema assets

These files are copied without transformation from the official SUNAT SFS distribution. They are used only to validate the XML structure of a user-supplied UBL 2.1 `Invoice` locally.

- Official SUNAT page: <https://cpe.sunat.gob.pe/guias-y-manuales>
- Official linked archive: <https://www2.sunat.gob.pe/facturador/SFS_v-2.8.zip>
- Archive version: SFS 2.8
- Observed HTTP `Last-Modified`: `2026-12-22T11:32:06Z`
- Retrieved locally: `2026-12-25`
- Archive size: `94,933,657` bytes
- Archive SHA-256: `21B4B1E25E20C976021191BA332A3DA9723967597DFA1ACD7C628F0C97F9975D`
- Root asset: `maindoc/UBL-Invoice-2.1.xsd`
- Retained assets: the 14-file local dependency closure of that root XSD, preserving `common/` and `maindoc/` paths. Individual SHA-256 values and sizes are in `manifest.json`.

The dedicated `Archivo XSD - 2.1` link on the same SUNAT page was also checked, but SUNAT's host returned HTTP 403 to the local downloader. No bytes from that URL were accepted. The retained schemas therefore come from the official SUNAT SFS 2.8 archive, not from a reconstruction or third-party mirror.

This XSD check reports XML parse and schema-structure findings only. It does not validate SUNAT business rules, catalogs, signatures, certificates, tax treatment, issuer eligibility, CDR behavior, or electronic issuance. It never stores the submitted XML, creates a fiscal document, changes receivables, or contacts SUNAT/OSE.
