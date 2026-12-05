"""Preserve the old native pilot restriction except for the explicitly enabled OIDC App flow."""

def adapt_policy(source: bytes) -> bytes:
    if b'StageMobilePilot::TENANT' not in source:
        return source
    member = b"->where('slug', StageMobilePilot::TENANT)"
    root = b"Tenant::where('slug', StageMobilePilot::TENANT)"
    assert source.count(member) == 1 and source.count(root) == 1, 'Unknown native pilot policy; manual review required'
    condition = b"->when(!app(MobileKeycloakRegistration::class)->configured(), fn ($q) => $q->where('slug', StageMobilePilot::TENANT))"
    result = source.replace(member,condition).replace(root,b'Tenant::query()'+condition)
    assert result.count(b"whereIn('slug', config('clubunio-mobile.public_identity.tenant_slugs', []))") == 2
    return result
