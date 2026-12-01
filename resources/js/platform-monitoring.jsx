import React, { useEffect, useRef, useState } from 'react';

function MetricSeries({ series, label, unit, locale, aggregation }) {
    const valid=series.points.filter(point=>point.value!==null && Number.isFinite(Number(point.value)));
    const numbers=valid.map(point=>Number(point.value));
    const times=series.points.map(point=>Date.parse(point.at)).filter(Number.isFinite);
    if(!valid.length || !times.length)return null;
    const min=Math.min(0,...numbers), max=Math.max(...numbers,min+1);
    const from=Math.min(...times), to=Math.max(...times,from+1);
    const x=time=>12+(Date.parse(time)-from)/(to-from)*576;
    const y=value=>148-(Number(value)-min)/(max-min)*128;
    const paths=[];let path=[], previous=null;
    for(const point of series.points){
        const time=Date.parse(point.at);
        if(point.value===null || !Number.isFinite(Number(point.value)) || !Number.isFinite(time) || (previous!==null && time-previous>Math.max(120000,Number(series.resolution_seconds || 60)*2000))){
            if(path.length)paths.push(path.join(' '));path=[];
        }
        if(point.value!==null && Number.isFinite(Number(point.value)) && Number.isFinite(time))path.push(`${path.length?'L':'M'}${x(point.at).toFixed(2)},${y(point.value).toFixed(2)}`);
        previous=time;
    }
    if(path.length)paths.push(path.join(' '));
    const format=value=>new Intl.NumberFormat(locale,{maximumFractionDigits:2}).format(value);
    return <figure className="cu-platform-series"><figcaption><strong>{label}</strong><span>{series.source} · {unit} · {aggregation}</span></figcaption>
        <svg viewBox="0 0 600 170" role="img" aria-label={`${label}: ${format(numbers.at(-1))} ${unit}`}><line x1="12" y1="148" x2="588" y2="148" stroke="currentColor" opacity=".1"/>{paths.map((d,index)=><path d={d} fill="none" stroke="var(--cu-brand-accent)" strokeWidth="2.5" key={index}/>)}{valid.length===1 && <circle cx={x(valid[0].at)} cy={y(valid[0].value)} r="4" fill="var(--cu-brand-color)"/>}</svg>
        <div className="cu-platform-series-axis"><time dateTime={new Date(from).toISOString()}>{new Date(from).toLocaleTimeString(locale,{hour:'2-digit',minute:'2-digit'})}</time><time dateTime={new Date(to).toISOString()}>{new Date(to).toLocaleTimeString(locale,{hour:'2-digit',minute:'2-digit'})}</time></div>
        <details className="cu-platform-disclosure"><summary>{label} · {valid.length}</summary><div className="table-scroll"><table><tbody>{series.points.map((point,index)=><tr key={index}><th scope="row"><time dateTime={point.at}>{new Date(point.at).toLocaleString(locale)}</time></th><td>{point.value===null?'—':format(point.value)} {unit}</td></tr>)}</tbody></table></div></details>
    </figure>;
}

export function MonitoringWorkspace({ snapshot:initial, labels, endpoints, poll_seconds=30, csrf }) {
    const [snapshot,setSnapshot]=useState(initial), [failed,setFailed]=useState(false);
    const active=useRef(true);
    const locale=document.documentElement.lang;
    useEffect(()=>{
        let abort=null, running=false;
        active.current=true;
        async function update(){
            if(document.hidden || running)return;
            running=true;abort=new AbortController();
            const timeout=setTimeout(()=>abort.abort(),15000);
            try{
                const url=new URL(endpoints.data,location.href);
                if(url.origin!==location.origin)throw new Error('MONITOR_ORIGIN');
                const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store',signal:abort.signal});
                if(!response.ok)throw new Error('MONITOR_REPLY');
                const value=await response.json();
                if(!Array.isArray(value.latest) || !Array.isArray(value.alerts))throw new Error('MONITOR_SHAPE');
                if(active.current){setSnapshot(value);setFailed(false);}
            }catch(error){if(active.current)setFailed(true);}finally{clearTimeout(timeout);running=false;}
        }
        const timer=setInterval(update,Math.max(15,Number(poll_seconds))*1000);
        document.addEventListener('visibilitychange',update);
        return ()=>{active.current=false;abort?.abort();clearInterval(timer);document.removeEventListener('visibilitychange',update);};
    },[endpoints.data,poll_seconds]);
    const format=value=>new Intl.NumberFormat(locale,{maximumFractionDigits:2}).format(value);
    const metricName=metric=>labels.metrics[metric] || metric;
    const availability=snapshot.availability;
    return <div data-platform-monitoring-react>
        {!snapshot.ready && <p role="status" className="notice">{labels.migration_required}</p>}
        <section className="platform-section"><h2>{labels.current}</h2><p className="cu-platform-muted"><time dateTime={snapshot.as_of}>{labels.as_of.replace(':time',new Date(snapshot.as_of).toLocaleString(locale))}</time></p>{failed && <p role="status" className="notice">{labels.states.unknown}</p>}
            <div className="cu-platform-grid">{snapshot.latest.length ? snapshot.latest.map(metric=>{
                const stale=failed || metric.stale || Date.now()-Date.parse(metric.observed_at)>180000;
                const state=stale?'stale':metric.state;
                return <article className="cu-platform-card cu-platform-live-metric" data-state={state} key={`${metric.source}:${metric.metric}`}><span className="platform-eyebrow">{metric.source}</span><h3>{metricName(metric.metric)}</h3><strong>{metric.value===null?labels.unknown:format(metric.value)}</strong><span>{labels.units[metric.unit]}</span><p className="cu-platform-muted">{labels.states[state]}</p><time dateTime={metric.observed_at}>{new Date(metric.observed_at).toLocaleTimeString(locale)}</time></article>;
            }):<p>{labels.no_samples}</p>}</div>
        </section>
        <section className="platform-section"><h2>{labels.public_availability}</h2><p>{labels.availability_hint}</p><div className="owner-kpis"><article className="owner-card"><span>{labels.observed_availability}</span><strong>{availability.availability_percent===null?labels.unknown:`${format(availability.availability_percent)} %`}</strong></article><article className="owner-card"><span>{labels.coverage}</span><strong>{availability.coverage_percent===null?labels.unknown:`${format(availability.coverage_percent)} %`}</strong><p>{availability.observed} / {availability.expected}</p></article></div></section>
        {!!snapshot.series.length && <section className="platform-section"><h2>{labels.window}</h2><div className="cu-platform-grid cu-platform-action-grid">{snapshot.series.filter(series=>['cpu_percent','memory_percent','disk_percent','db_latency_ms','https_latency_ms','queue_support_depth','queue_push_depth'].includes(series.metric)).map(series=><MetricSeries key={`${series.source}:${series.metric}`} series={series} aggregation={labels[series.aggregation==='min'?'aggregation_min':'aggregation_max'].replace(':seconds',series.resolution_seconds || 60)} label={metricName(series.metric)} unit={labels.units[snapshot.latest.find(metric=>metric.metric===series.metric && metric.source===series.source)?.unit] || ''} locale={locale}/>)}</div></section>}
        <section className="platform-section"><h2>{labels.inbox}</h2><div className="owner-evidence">{snapshot.alerts.length?snapshot.alerts.map(alert=><article className="cu-platform-card" data-state={alert.state} key={alert.id}><h3>{metricName(alert.metric)}</h3><p>{alert.source} · {labels.alert_states[alert.state]}</p><time dateTime={alert.opened_at}>{new Date(alert.opened_at).toLocaleString(locale)}</time>{alert.resolved_at && <p>{labels.resolved_at}: {new Date(alert.resolved_at).toLocaleString(locale)}</p>}{alert.acknowledged_at?<p>{labels.acknowledged}</p>:<form method="post" action={endpoints.ack.replace('{id}',encodeURIComponent(alert.id))}><input type="hidden" name="_token" value={csrf}/><button>{labels.acknowledge}</button></form>}</article>):<p>{labels.no_alerts}</p>}</div></section>
    </div>;
}
