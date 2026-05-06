## Overall provisioning flow (as implied by `provision()` + `assembleAttributes()`)

### Common (People + Groups)
- **Determine subject type**
    - If `provisioningData['CoPerson']['id']` exists ⇒ treat as **Person** entry.
    - If `provisioningData['CoGroup']['id']` exists ⇒ treat as **Group** entry.
- **Build outbound attribute set**
    - Start with `objectclass => []`.
    - Load **configured attribute export rules** (per objectclass + attribute).
    - Load **attribute groupings** (a “grouping” can define a type applied to multiple attributes).
    - Iterate through **supported objectclasses**, deciding which apply and which are enabled.
- **Add extra objectclasses (string lists)**
    - If configured, append comma-separated:
        - `person_ocs` to Person entries
        - `group_ocs` to Group entries
- **Sanity/cleanup after assembling**
    - Ensure DN component values (especially multivalued DN attrs) are present in the outgoing attribute list.
    - Deduplicate values in multivalued attributes (case-insensitive), trim whitespace, convert CRLF to `$`.
    - **Modify + attribute options enabled**: query current LDAP record and emit “empty array” deletes for old option-variants that are no longer emitted (eg `cn;lang-es`).
    - If an **optional objectclass** is missing one of its **required attributes**, drop that objectclass from the outgoing `objectclass` list (to avoid schema violations where possible).

---

## Operation policies (Add vs Modify vs Rename vs Delete)

### Add
- Only emit attributes that have values (or are required/enabled by config).
- For some attributes, **empty values are not allowed on add** (they are omitted rather than sent as empty).
- If the target schema requires a non-empty attribute and it cannot be populated, LDAP will likely reject the add (objectclass violation).

### Modify
- The assembler uses a consistent pattern to **remove** attributes in LDAP by sending an **empty array** for that attribute:
    - If the attribute is enabled but no value is found ⇒ emit `attr => []` (for a lot of attributes).
    - For certain attributes where empty is invalid on add, modify-mode can still send `[]` to clear old values.
- **Unconfigured attribute handling** (policy knob)
    - If `uam == Remove`: for attributes that are supported but no longer configured/exported, emit `attr => []` to remove them **(except “serverInternal” attrs)**.
    - If not `Remove`: leave previously-existing LDAP values alone for attributes you no longer export.
- **Attribute Options (“attropts”) complicates modify**
    - Because options create “variant names” like `mail;lang-es`, the code queries the current LDAP entry and removes variants that:
        - are currently present in LDAP,
        - are “managed” attributes (configured for export),
        - but are no longer emitted by current assembly.

### Rename (DN change)
- The modify path explicitly references an **old DN** (`dns['olddn']`) when querying current LDAP during modify with attribute options.
- Policy implication: **rename is treated as a special modify sequence**:
    - You must still be able to read/update the entry by the **old DN** until the rename completes.
    - After rename, subsequent operations should use the **new DN**.
- DN generation itself is outside the shown snippet, but `assembleAttributes()` ensures **DN attributes** (multivalued) are included in the outbound attributes.

### Delete (deprovision)
- Not shown directly in the provided `assembleAttributes()` excerpt.
- Policy implication: delete is **not** implemented by “attribute emptying”; it would be a distinct LDAP delete operation in `provision()`.

---

## Schema-by-schema behavior (what gets populated, for People vs Groups)

> Below, “Enabled” means: attribute is **required by schema** OR configured with `export=true` for that objectclass/attribute.

### Plugin-handled objectclasses (People only)
- If an objectclass is marked as handled by a plugin:
    - Only **People** are supported (Groups are skipped).
    - Plugin returns attributes; then the code filters them down to **only configured attributes**.
    - **Add**: any `attr => []` values returned by plugin are removed (won’t be sent).
    - **Modify**: `attr => []` may be kept to signal deletion.

---

## People schemas

### `inetOrgPerson` / name-ish attributes (as assembled here)
- **`cn`**
    - Person: generated from **PrimaryName** (`generateCn(PrimaryName)`).
    - If attribute options enabled and PrimaryName has `language`: emit `cn;lang-XX`.
- **`givenName`**
    - From PrimaryName.given (with language option if enabled).
    - If missing, still set to `"."`? (The `"."` fallback is explicitly for `sn`, but `givenName` is assumed present by registry rules.)
- **`sn`**
    - From PrimaryName.family; if missing ⇒ set to `"."` (because person schema requires it).
    - Language option possible (`sn;lang-XX`) if enabled.

### Multi-name display attributes
- **`displayName`, `eduPersonNickname`, `voPersonAuthorName`**
    - Iterate all `Name` records, emit `generateCn(name)` for each matching type (if typed).
    - If attribute options enabled and name has language: `attr;lang-XX`.
    - If attribute is single-valued: stop at first match.

### Role-derived attributes (from `CoPersonRole`)
- **`eduPersonAffiliation`, `eduPersonScopedAffiliation`**
    - Take role `affiliation`, map via CO’s affiliation map.
    - Scoped variant appends `@scope_suffix` **only if configured**; otherwise skip emitting scoped value.
    - With attribute options enabled: per-role variants `...;role-{roleId}`.
    - **Modify**: if no role values found ⇒ emit empty array to remove.
- **`employeeType`, `voPersonAffiliation`**
    - From role affiliation (no scope behavior unless explicitly in that attr).
    - **Modify**: empty array if not found.
- **`o`, `ou`, `title`**
    - From corresponding role fields.
    - **Modify**: empty array if not found.

### Identifier / email / URL attributes (Person or Org Identity depending on config)
Applies to:  
`eduPersonOrcid`, `eduPersonPrincipalName`, `eduPersonPrincipalNamePrior`, `eduPersonUniqueId`, `employeeNumber`, `uid`,  
`voPersonApplicationUID`, `voPersonExternalID`, `voPersonID`, `voPersonSoRID`, `mail`, `labeledURI`

Rules:
- Source selection:
    - If `use_org_value=true` for that attribute:
        - Pull from linked **OrgIdentity** values (for some attrs, possibly across multiple links).
    - Else pull from **Person** models (Identifier/EmailAddress/Url).
- Type filtering:
    - May be constrained by configured type (from grouping or explicit attribute type).
    - `eduPersonOrcid` forces type to ORCID.
- Special formatting:
    - `eduPersonUniqueId`: only emitted if `scope_suffix` configured; value becomes `identifier@scope`.
    - `voPersonApplicationUID` with attribute options enabled:
        - Emits `voPersonApplicationUID;app-{serviceShortLabel}` based on identifier type → service label mapping.
        - If no label mapping exists, identifier is not exported.
    - `labeledURI`: if Url has description ⇒ `"url description"` appended.
- **Modify**: if enabled but no matching values found ⇒ emit `attr => []` to remove.

### Password / auth / credential-ish attributes
- **`userPassword`**
    - On modify: start with `userPassword => []`, then add supported hashes.
    - Only supports salted SHA1 (`{SSHA}`) from Password records of type `'SH'`; silently ignores other types.
- **`sshPublicKey`**
    - On modify: start empty array, then append all active SSH keys as `"type key comment"`.
- **`voPersonApplicationPassword`** (only if attribute options enabled)
    - Emits per-application values `...;app-{short_label}` if:
        - authenticator mapping matches password authenticator,
        - service has no group restriction OR person is in that service group.
    - Password type formatting:
        - `'CR'` ⇒ `(CRYPT)....`
        - `'SH'` ⇒ `{SSHA}....`
        - default ⇒ raw.

### Status / agreements / certs / tokens
- **`voPersonStatus`**
    - Emits overall person status.
    - With attribute options enabled: also emits per-role status `...;role-{roleId}`.
- **`voPersonPolicyAgreement`**
    - Emits URLs for active T&C agreements with a recorded agreement time.
    - With attribute options: `...;time-{unixTimestamp}`.
    - Without options:
        - If none and **add** ⇒ omit attribute entirely.
- **`voPersonCertificateDN`, `voPersonCertificateIssuerDN`**
    - With attribute options: `...;scope-{certificateId}`.
    - Without options:
        - If none and **add** ⇒ omit attribute.
- **`voPersonToken`**
    - Emits TOTP serial(s).
    - With attribute options: `...;type-totp`.
    - Without options:
        - If none and **add** ⇒ omit attribute.

### Membership-derived attributes (People side)
- **`isMemberOf`** (eduMember objectclass)
    - For each group membership where `member=true`, emit group name(s).
    - **Modify**: if none ⇒ emit empty array.

### Entitlements (People side)
- **`eduPersonEntitlement`**
    - Only for Person status **Active** or **GracePeriod**:
        - map CO group IDs → entitlement values via CO Service mapping.
    - **Modify**: if not eligible or none ⇒ emit empty array.
    - **Add**: if empty ⇒ omit attribute.

### POSIX account attributes (People side)
Applies to: `uidNumber`, `gidNumber`, `homeDirectory`, `loginShell`, `gecos` and `voPosixAccount*` variants.
- Only emitted for Person statuses in `$this->personStatuses` (note: includes suspended/expired/locked to preserve referential integrity).
- If objectclass is:
    - `posixAccount`: emit only for the configured `cluster_id` (single cluster), no attribute options.
    - `voPosixAccount`: requires attribute options enabled; can emit per cluster using `;scope-{clusterLabel}`.
- `gidNumber` resolution:
    - Prefer from provisioningData group membership + identifier lookup.
    - If missing but primary group is set (CO-1741): fetch group identifier directly from DB as fallback.

### Internal server attribute
- **`pwdAccountLockedTime`**
    - If person status is **Expired** or **Suspended** ⇒ set to `'000001010000Z'`.
    - Else if modify ⇒ clear with empty array.

---

## Group schemas

### Group naming / description
- **`cn`**
    - For `groupOfNames`: cn = CO Group name (always present; DN is also built from group name).
    - For `posixGroup`: cn derived from identifier type defined by configured cluster’s `groupname_type` (requires `posixAccount` enabled + `cluster_id` set).
    - For `voPosixGroup` (attr options enabled): emits `cn;scope-{clusterLabel}` per cluster, using that cluster’s `groupname_type`.
- **`description`**
    - If group description non-empty ⇒ emit it. Blank description is not emitted.

### Membership / ownership (Group entries)
- **`member`** (groupOfNames)
    - Populated with member DNs (`dnsForMembers()`).
    - If empty ⇒ throws `UnderflowException('member')` because groupOfNames requires at least one member.
- **`owner`**
    - Populated with owner DNs (`dnsForOwners()`).
    - If none:
        - Add: omit (no owners attribute)
        - Modify: emit empty array to remove existing owners
- **`hasMember`** (eduMember objectclass, group side)
    - Maps active group members to identifiers of the configured type.
    - If none:
        - Add: omit (since not required)
        - Modify: emit empty array to clear old values
- **Active membership snapshot**
    - For group-related objectclasses, code explicitly re-fetches active members (interim CO-1348 workaround), filtering by:
        - person status Active/GracePeriod
        - member validity window (`valid_from`/`valid_through`)

### POSIX group attributes
- **`gidNumber`**
    - `posixGroup`: uses configured cluster’s `gid_type` identifier for the group (requires `posixAccount` enabled + cluster selected).
    - `voPosixGroup` (attr options enabled): emits `gidNumber;scope-{clusterLabel}` per cluster using that cluster’s `gid_type`.
- **`memberUid`**
    - `posixGroup`: uses configured cluster’s `uid_type`, maps members to that identifier type.
    - `voPosixGroup`: emits `memberUid;scope-{clusterLabel}` per cluster using each cluster’s `uid_type`.
    - If no members:
        - Add: omit (not required)
        - Modify: emit empty array to clear

---

## Cross-cutting rules you’ll likely want to preserve in a migration

- **Attribute removal is explicit on modify** via `attr => []` (and more aggressive when `uam=Remove`).
- **Attribute Options (“attropts”)** introduce *variant attribute names* and require:
    - tagging outputs (`;lang-`, `;role-`, `;app-`, `;scope-`, `;time-`, `;type-`)
    - and extra cleanup by reading current LDAP and deleting stale variants.
- **GroupOfNames must never be empty** (`member` required) ⇒ provisioning fails fast if there are no members.
- **Scoped affiliation + uniqueId require scope_suffix**; otherwise those scoped attributes are skipped.
- **POSIX cluster dependencies**
    - `posixGroup` behavior depends on `posixAccount` being enabled and a `cluster_id` being selected (because cluster settings live there).
- **Optional objectclass safety**
    - If an optional objectclass can’t satisfy a required attribute, the objectclass is removed from the outgoing list (best-effort to avoid LDAP schema violations).

