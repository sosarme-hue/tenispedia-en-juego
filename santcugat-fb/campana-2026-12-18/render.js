const {chromium}=require('playwright');const {spawn}=require('child_process');
(async()=>{const h=+process.argv[2],out=process.argv[3];const b=await chromium.launch();const p=await b.newPage({viewport:{width:1080,height:h}});
await p.goto('http://127.0.0.1:8765/reel.html?render=1&h='+h);await p.evaluate(()=>window.ready);
const ff=spawn('ffmpeg',['-y','-f','image2pipe','-framerate','30','-c:v','mjpeg','-i','-','-c:v','libx264','-preset','medium','-crf','18','-pix_fmt','yuv420p','-movflags','+faststart',out],{stdio:['pipe','ignore','inherit']});
const N=24*30;for(let i=0;i<N;i++){const d=await p.evaluate(t=>{draw(t);return document.getElementById('c').toDataURL('image/jpeg',.93)},i/30);ff.stdin.write(Buffer.from(d.split(',')[1],'base64'));}
ff.stdin.end();await new Promise(r=>ff.on('close',r));await b.close()})();
