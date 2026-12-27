"""Generate a disabled Keycloak registration profile. No realm writes or secrets."""
import argparse
import json
from uuid import UUID

FLOW='b22f51e8-819d-4735-b3f1-13f3577d9fa5'
ACR='clubunio-mobile-mfa'


def proposal(environment,tenant,site):
    if environment not in ('prod','stage') or type(tenant)!=int or tenant in (253,264) or not 0<tenant<10**16:
        raise ValueError('new club only')
    if str(UUID(site))!=site or UUID(site).version!=4:
        raise ValueError('site UUID')
    domain=f"erp-{tenant}"+("-stage" if environment=="stage" else "")+".clubunio.com"
    origin="https://"+domain
    return dict(clientId=f"clubunio-erp-{environment}-{tenant}",protocol="openid-connect",
                description="ClubUnio ERP "+site,rootUrl=origin,baseUrl=origin+"/desk",enabled=False,
                publicClient=False,standardFlowEnabled=True,implicitFlowEnabled=False,
                directAccessGrantsEnabled=False,serviceAccountsEnabled=False,fullScopeAllowed=False,
                clientAuthenticatorType="client-secret",defaultClientScopes=["basic","acr"],
                optionalClientScopes=[],authenticationFlowBindingOverrides={"browser":FLOW},
                redirectUris=[origin+"/api/method/clubunio_accounting.sso.callback"],webOrigins=[],
                attributes={"pkce.code.challenge.method":"S256","acr.loa.map":json.dumps({ACR:"2"}),
                            "default.acr.values":ACR,"minimum.acr.value":ACR})


if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('environment',choices=('stage','prod'))
    parser.add_argument('tenant',type=int)
    parser.add_argument('site')
    print(json.dumps(proposal(**vars(parser.parse_args())),indent=2))
