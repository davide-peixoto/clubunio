import assert from 'node:assert/strict';
import {readFile,writeFile,mkdir} from 'node:fs/promises';
import {resolve} from 'node:path';
import {pathToFileURL} from 'node:url';
const {chromium}=await import(pathToFileURL(resolve('storage/app/private/clubhouse-browser/node_modules/playwright/index.mjs')).href);
const out=resolve('storage/app/private/clubhouse-signage-qa');await mkdir(out,{recursive:true});
const browser=await chromium.launch({executablePath:process.env.CLUBUNIO_CHROMIUM || 'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
const results=[];
async function newPage(options){
    const page=await browser.newPage(options);
    // Serve the exact local assets in-process: no dependency on a leftover development server.
    await page.route('http://127.0.0.1:8096/**',async route=>{
        const path=decodeURIComponent(new URL(route.request().url()).pathname);
        const file=resolve('public','.'+path);
        if(!file.startsWith(resolve('public')+'\\'))return route.abort();
        try{
            const body=await readFile(file);
            const contentType=path.endsWith('.js')?'application/javascript':path.endsWith('.css')?'text/css':path.endsWith('.svg')?'image/svg+xml':path.endsWith('.png')?'image/png':'application/octet-stream';
            await route.fulfill({body,contentType});
        }catch{await route.fulfill({status:404,body:'Not found'});}
    });
    return page;
}
try{
    for(const locale of ['de','en'])for(const variant of ['club','clubunio','empty','long'])for(const width of [1920,1280,390]){
        const height=width===1920?1080:width===1280?720:844;
        const page=await newPage({viewport:{width,height}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
        const html=await readFile(resolve(out,`${locale}-${variant}.html`),'utf8');
        await page.route('**/fixture',route=>route.fulfill({contentType:'text/html',body:html}));
        await page.goto('http://127.0.0.1:8096/fixture');await page.waitForFunction(()=>!!window.ClubhouseSignage);
        await page.evaluate(()=>Promise.all([...document.images].map(img=>img.complete?Promise.resolve():new Promise(r=>{img.onload=r;img.onerror=r;}))));
        await page.waitForTimeout(100);
        const stats=await page.evaluate(()=>{
            const board=document.querySelector('.chs-board'), main=board.querySelector('.chs-main');
            const overflow=[...main.querySelectorAll('[data-chs-row]:not([hidden])')].filter(n=>n.getBoundingClientRect().bottom>n.closest('[data-chs-pages]').getBoundingClientRect().bottom+2).map(n=>n.textContent.trim());
            return {horizontal:document.documentElement.scrollWidth>innerWidth+1,overflow,bodyHeight:board.scrollHeight,viewport:innerHeight,
                visibleSponsors:board.querySelectorAll('.chs-sponsor:not([hidden])').length,allItems:board.querySelectorAll('.chs-menu-row').length,
                footer:board.querySelector('.chs-sponsors')?.getBoundingClientRect().bottom};
        });
        assert.equal(stats.horizontal,false,`${locale}/${variant}/${width}: horizontal overflow`);
        if(width>700){assert.deepEqual(stats.overflow,[],`${locale}/${variant}/${width}: clipped rows`);assert.ok(stats.bodyHeight<=height+2,`Board overflow ${JSON.stringify(stats)}`);assert.ok(!stats.footer||stats.footer<=height+2,'Footer clipped');}
        assert.deepEqual(errors,[]);
        if(locale==='de'&&['club','clubunio'].includes(variant)&&[1920,390].includes(width))await page.screenshot({path:resolve(out,`${locale}-${variant}-${width}.png`),fullPage:true});
        results.push({locale,variant,width,...stats});await page.close();
    }
    // Preview dimensions must match the existing sports display at the same viewport.
    for(const [width,height] of [[1920,1080],[1280,720]]){
        const page=await newPage({viewport:{width,height}});
        let html=await readFile(resolve(out,'de-club.html'),'utf8');
        html=html.replace('</head>','<link rel="stylesheet" href="/css/clubunio-signage.css"></head>')
            .replace('<body class="chs-kiosk">','<body style="margin:0"><div class="sg-preview"><div class="sg-board"></div></div><div class="sg-preview">')
            .replace('</body>','</div></body>');
        await page.route('**/preview',route=>route.fulfill({contentType:'text/html',body:html}));
        await page.goto('http://127.0.0.1:8096/preview');await page.waitForFunction(()=>!!window.ClubhouseSignage);
        const dimensions=await page.evaluate(()=>({sports:document.querySelector('.sg-board').getBoundingClientRect().height,clubhouse:document.querySelector('.chs-board').getBoundingClientRect().height}));
        assert.equal(dimensions.clubhouse,dimensions.sports,`Preview sizes differ: ${JSON.stringify(dimensions)}`);
        await page.close();
    }
    // Exercise the real player timers: pagination, network failure, recovery, permission withdrawal.
    const page=await newPage({viewport:{width:1920,height:1080}});await page.clock.install();
    const html=await readFile(resolve(out,'de-club.html'),'utf8');let status=200,requests=0;
    await page.route('**/fixture',route=>{requests++;return route.fulfill({status,contentType:'text/html',body:status===200?html:'Unavailable'});});
    await page.goto('http://127.0.0.1:8096/fixture');await page.waitForFunction(()=>!!window.ClubhouseSignage);
    const first=await page.locator('.chs-sponsor:visible').first().textContent();await page.clock.fastForward(18000);
    assert.notEqual(await page.locator('.chs-sponsor:visible').first().textContent(),first,'Sponsors failed to rotate');
    status=503;await page.clock.fastForward(60000);await page.waitForFunction(()=>!document.querySelector('.chs-stale').hidden);
    assert.ok(await page.locator('.chs-menu-row:visible').count()>0,'Last valid menu lost');
    status=200;await page.clock.fastForward(60000);await page.waitForFunction(()=>document.querySelector('.chs-stale').hidden);
    status=404;await page.clock.fastForward(60000);await page.waitForFunction(()=>!document.querySelector('.chs-board'));
    assert.ok(requests>=5);await page.close();
    await writeFile(resolve(out,'browser-results.json'),JSON.stringify({layouts:results,rotation:true,stale:true,recovery:true,withdrawal:true},null,2));
    console.log(`${results.length} layouts and 2 matching preview sizes passed; pagination, stale state, recovery and withdrawal passed.`);
}finally{await browser.close();}
