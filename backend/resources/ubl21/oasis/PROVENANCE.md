# OASIS UBL 2.1 structural schemas

The CreditNote and DebitNote root schemas were downloaded directly from the OASIS UBL 2.1 OS release. Their shared dependency closure was compared by SHA-256 with the same OASIS release before being copied from the already retained project assets. The root schema checksums and each dependency checksum and byte length are pinned in manifest.json.

This directory is used only to report generic UBL 2.1 XSD structural conformance. It does not validate SUNAT profile rules, tax catalogs, signatures, certificates, issuer eligibility, CDRs, fiscal state, nor does it emit or persist a fiscal document. SUNAT Invoice validation remains separately pinned to the SFS 2.8 asset set under resources/sunat/ubl21.