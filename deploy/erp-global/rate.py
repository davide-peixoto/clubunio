# Preserve the 120/minute limit, isolate bridge traffic from interactive requests.
def rate(app,env,add):
    stage=env=='stage'
    route='clubunio.stage.erp-sites.authorize' if stage else 'clubunio.erp.authorize'
    old="'throttle:120,1'"
    for name,mark in [('routes/api.php' if stage else 'routes/erp-club-api.php',"Route::post('clubunio/"+('stage/' if stage else '')+"erp-sites/{tenant}/authorize'"),('bootstrap/cache/routes-v7.php',"'"+route+"' =>")]:
        body=(app/name).read_bytes()
        start=body.index(mark.encode())
        index=body.index(old.encode(),start)
        assert 0<index-start<450
        add(name,name,body[:index]+body[index:].replace(old.encode(),b"'throttle:120,1,erp-bridge-'",1))
