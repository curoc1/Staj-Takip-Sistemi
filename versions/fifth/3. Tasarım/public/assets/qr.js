'use strict';
(() => {
    const libs = new Map();
    function lib(name) {
        if (typeof window[name] === 'function') return Promise.resolve(window[name]);
        if (!libs.has(name)) {
            const script = document.createElement('script');
            libs.set(name,new Promise((resolve,reject) => {
                script.onload = () => resolve(window[name]);
                script.onerror = () => { libs.delete(name); reject(new Error(name)); };
                script.src = '/assets/vendor/'+name+'.js?v=1';
                document.head.append(script);
            }));
        }
        return libs.get(name);
    }
    function draw(canvas, make) {
        const code = make(0, 'M');
        code.addData(location.origin + '/qr/s/' + canvas.dataset.qrLabel);
        code.make();
        const cells = code.getModuleCount();
        const scale = 12;
        canvas.width = canvas.height = (cells+8)*scale;
        const g = canvas.getContext('2d');
        g.fillStyle = '#fff';
        g.fillRect(0,0,canvas.width,canvas.height);
        g.fillStyle = '#000';
        for (let y=0;y<cells;y++) for (let x=0;x<cells;x++) {
            if (code.isDark(y,x)) g.fillRect((x+4)*scale,(y+4)*scale,scale,scale);
        }
    }

    window.stsPage.register(view => {
        const panel = document.querySelector('[data-qr-panel]');
        if (!panel) return;
        const canvases = panel.querySelectorAll('canvas[data-qr-label]');
        if (canvases.length) lib('qrcode').then(make => {
            if (view.signal.aborted) return;
            for (const canvas of canvases) {
                draw(canvas,make);
                const card = canvas.closest('.qr-site');
                const print = card.querySelector('[data-qr-print]');
                print.disabled = false;
                view.on(print,'click',() => {
                    card.classList.add('qr-printing');
                    window.print();
                });
                view.on(window,'afterprint',() => card.classList.remove('qr-printing'));
            }
        }).catch(() => {
            for (const node of canvases) node.replaceWith('Kod çizilemedi. Sayfayı yeniden açın.');
        });

        const start = panel.querySelector('[data-qr-start]');
        if (!start) return;
        const stop = panel.querySelector('[data-qr-stop]');
        const video = panel.querySelector('[data-qr-feed]');
        const hint = panel.querySelector('[data-qr-hint]');
        const frame = document.createElement('canvas');
        const ctx = frame.getContext('2d',{willReadFrequently:true});
        let timer, turn=0;
        function close() {
            turn++;
            clearTimeout(timer);
            video.srcObject?.getTracks().forEach(t=>t.stop());
            video.srcObject=null;
            video.hidden=stop.hidden=true;
            start.disabled=start.hidden=false;
            hint.textContent='Kamera kapalı.';
        }
        view.cleanup(close);
        view.on(window,'pagehide',close);
        view.on(document,'visibilitychange',()=>{ if (document.hidden) close(); });
        view.on(stop,'click',close);
        view.on(start,'click',async () => {
            const run=++turn;
            start.disabled=true;
            stop.hidden=false;
            hint.textContent='Kamera izni bekleniyor…';
            try {
                const stream=await navigator.mediaDevices.getUserMedia({video:{facingMode:{ideal:'environment'}},audio:false});
                if (run!==turn) { stream.getTracks().forEach(t=>t.stop()); return; }
                video.srcObject=stream;
                video.hidden=false;
                start.hidden=true;
                const [decode]=await Promise.all([lib('jsQR'),video.play()]);
                if (run!==turn) return;
                hint.textContent='İşletmedeki karekodu kameraya gösterin.';
                function tick() {
                    if(run!==turn) return;
                    if (video.readyState>=2 && video.videoWidth) {
                        const size=Math.min(video.videoWidth,video.videoHeight);
                        frame.width=frame.height=Math.min(size,720);
                        ctx.drawImage(video,(video.videoWidth-size)/2,(video.videoHeight-size)/2,size,size,0,0,frame.width,frame.height);
                        const pixels=ctx.getImageData(0,0,frame.width,frame.height);
                        const hit=decode(pixels.data,frame.width,frame.height,{inversionAttempts:'dontInvert'});
                        if (hit) {
                            const raw=hit.data;
                            const route=raw.startsWith(location.origin) ? raw.slice(location.origin.length) : '';
                            if (/^\/qr\/s\/[0-9a-f]{40}$/.test(route)) {
                                close();
                                const link=document.createElement('a');
                                link.href=route;
                                link.hidden=true;
                                panel.append(link);
                                link.click();
                                link.remove();
                                return;
                            }
                            hint.textContent='Bu kod bu sisteme ait değil. İşletmenin staj kodunu okutun.';
                        }
                    }
                    timer=setTimeout(tick,180);
                }
                tick();
            } catch {
                if (run!==turn) return;
                close();
                hint.textContent='Kamera açılamadı. Kamera iznini kontrol edin veya telefonunuzun kamerasıyla kodu okutun.';
            }
        });
    });
})();
