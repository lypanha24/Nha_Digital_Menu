(() => {
  const paper=document.getElementById('receiptPaper');
  const save=document.getElementById('saveReceipt');
  const status=document.getElementById('receiptSaveStatus');
  if(!paper||!save)return;
  const width=320,pad=17,content=width-pad*2;
  const text=node=>(node?.textContent||'').replace(/\s+/g,' ').trim();
  const fontFamily=getComputedStyle(paper).fontFamily;
  const words=typeof Intl.Segmenter==='function'?new Intl.Segmenter('km',{granularity:'word'}):null;
  const graphemes=typeof Intl.Segmenter==='function'?new Intl.Segmenter('km',{granularity:'grapheme'}):null;
  const font=(size,bold=false)=>(bold?'700 ':'400 ')+size+'px '+fontFamily;

  function layoutReceipt() {
    const measure=document.createElement('canvas').getContext('2d');
    if(!measure)throw new Error('Canvas unavailable');
    const commands=[];
    let y=18;
    function wrap(value,max,fontValue) {
      measure.font=fontValue;
      const pieces=words?[...words.segment(value)].map(x=>x.segment):value.split(/(\s+)/);
      const lines=[];
      let line='';
      function append(piece) {
        if(line&&measure.measureText(line+piece).width>max){
          lines.push(line.trimEnd());line='';
        }
        line+=line?piece:piece.trimStart();
      }
      for(const piece of pieces) {
        if(measure.measureText(piece).width<=max)append(piece);
        else {
          const chars=graphemes?[...graphemes.segment(piece)].map(x=>x.segment):Array.from(piece);
          chars.forEach(append);
        }
      }
      if(line||!lines.length)lines.push(line.trimEnd());
      return lines;
    }
    function drawLines(lines,x,top,f,align='left',lineHeight=18,color='#171717') {
      lines.forEach((value,index)=>commands.push({type:'text',value,x,y:top+index*lineHeight,font:f,align,color}));
      return lines.length*lineHeight;
    }
    function centered(value,size,bold=false) {
      const f=font(size,bold),lh=size+7;
      y+=drawLines(wrap(value,content,f),width/2,y,f,'center',lh);
    }
    function divider() {
      y+=6;commands.push({type:'line',y});y+=8;
    }
    function row(label,value,size=11,bold=false) {
      const leftFont=font(size,bold),rightFont=font(size,true),lh=size+7;
      const leftW=content*0.42,rightW=content-leftW-8;
      const h1=drawLines(wrap(label,leftW,leftFont),pad,y,leftFont,'left',lh);
      const h2=drawLines(wrap(value,rightW,rightFont),width-pad,y,rightFont,'right',lh);
      y+=Math.max(h1,h2)+2;
    }
    function rows(selector) {
      paper.querySelectorAll(selector).forEach(div=>{
        const large=div.classList.contains('total');
        row(text(div.querySelector('span')),text(div.querySelector('b')),large?16:11,large);
      });
    }
    const logo=paper.querySelector('.receipt-brand img');
    if(logo?.naturalWidth&&logo?.naturalHeight) {
      const size=54,ratio=Math.min(size/logo.naturalWidth,size/logo.naturalHeight);
      commands.push({type:'image',image:logo,x:(width-logo.naturalWidth*ratio)/2,y,
        w:logo.naturalWidth*ratio,h:logo.naturalHeight*ratio});y+=size+6;
    }
    centered(text(paper.querySelector('.receipt-brand h1')),16,true);
    paper.querySelectorAll('.receipt-brand p').forEach(p=>centered(text(p),11));
    centered(text(paper.querySelector('.receipt-brand h2')),13,true);
    divider();
    paper.querySelectorAll('.receipt-details>div').forEach(div=>{
      if(div.classList.contains('receipt-number')){
        const label=font(11),id=font(12,true);
        y+=drawLines(wrap(text(div.querySelector('span')),content,label),pad,y,label,'left',18);
        y+=drawLines(wrap(text(div.querySelector('b')),content,id),pad,y,id,'left',19)+4;
      }else row(text(div.querySelector('span')),text(div.querySelector('b')));
    });
    divider();
    paper.querySelectorAll('.receipt-order').forEach(order=>{
      const headingFont=font(11,true);
      y+=drawLines(wrap(text(order.querySelector('h3')),content,headingFont),pad,y,headingFont,'left',18)+3;
      order.querySelectorAll('.receipt-item').forEach(item=>{
        const value=text(item.querySelector('b')),priceFont=font(12,true);
        measure.font=priceFont;
        const rightW=Math.min(content*0.45,Math.max(65,measure.measureText(value).width+5));
        const leftW=content-rightW-8;
        const start=y;
        const name=font(12,true);
        y+=drawLines(wrap(text(item.querySelector('strong')),leftW,name),pad,y,name,'left',19);
        item.querySelectorAll('small').forEach(detail=>{
          const f=font(10);
          y+=drawLines(wrap(text(detail),leftW,f),pad,y,f,'left',16,'#454545');
        });
        const priceH=drawLines(wrap(value,rightW,priceFont),width-pad,start,priceFont,'right',19);
        y=Math.max(y,start+priceH)+6;
      });
      const total=order.querySelector('.receipt-row');
      row(text(total?.querySelector('span')),text(total?.querySelector('b')));
      divider();
    });
    rows('.receipt-totals .receipt-row');
    divider();
    if (paper.querySelector('.receipt-payment')) {
      rows('.receipt-payment .receipt-row');
      divider();
    }
    const khqr = paper.querySelector('.receipt-khqr img');
    if (khqr?.naturalWidth && khqr?.naturalHeight) {
      const khqrTitle = text(paper.querySelector('.receipt-khqr p'));
      if (khqrTitle) centered(khqrTitle, 11, true);
      const maxQr = 170;
      const ratio = Math.min(maxQr / khqr.naturalWidth, maxQr / khqr.naturalHeight);
      const qw = khqr.naturalWidth * ratio, qh = khqr.naturalHeight * ratio;
      commands.push({type:'image', image:khqr, x:(width - qw) / 2, y:y + 4, w:qw, h:qh});
      y += qh + 10;
      divider();
    }
    centered(text(paper.querySelector('.receipt-footer strong')),15,true);
    centered(text(paper.querySelector('.receipt-footer p')),11);
    return {commands,height:Math.ceil(y+13)};
  }

  function render({commands,height}) {
    // Scale down exceptionally long tickets to stay within common canvas limits.
    const scale=Math.min(3,16000/height);
    if(scale<1)throw new Error('Receipt too long');
    const canvas=document.createElement('canvas');
    canvas.width=Math.ceil(width*scale);canvas.height=Math.ceil(height*scale);
    const ctx=canvas.getContext('2d');
    if(!ctx)throw new Error('Canvas unavailable');
    ctx.scale(scale,scale);ctx.fillStyle='#fff';ctx.fillRect(0,0,width,height);
    ctx.textBaseline='top';
    commands.forEach(c=>{
      if(c.type==='text'){
        ctx.font=c.font;ctx.textAlign=c.align;ctx.fillStyle=c.color;ctx.fillText(c.value,c.x,c.y);
      }else if(c.type==='line'){
        ctx.strokeStyle='#777';ctx.lineWidth=.7;ctx.setLineDash([3,3]);ctx.beginPath();
        ctx.moveTo(pad,c.y);ctx.lineTo(width-pad,c.y);ctx.stroke();ctx.setLineDash([]);
      }else ctx.drawImage(c.image,c.x,c.y,c.w,c.h);
    });
    return canvas;
  }
  function message(value,error=false) {
    status.textContent=value;status.hidden=false;status.classList.toggle('error',error);
  }
  save.addEventListener('click',async()=>{
    if(save.disabled)return;
    save.disabled=true;message(window.staffT('កំពុងបង្កើតរូបវិក្កយបត្រ...'));
    try {
      if(document.fonts)await Promise.race([document.fonts.ready,new Promise(resolve=>setTimeout(resolve,2500))]);
      const imgs=[paper.querySelector('.receipt-brand img'), paper.querySelector('.receipt-khqr img')].filter(Boolean);
      for (const img of imgs) {
        if(!img.complete)await Promise.race([img.decode().catch(()=>{}),new Promise(resolve=>setTimeout(resolve,1500))]);
      }
      const canvas=render(layoutReceipt());
      const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/png'));
      if(!blob)throw new Error('PNG unavailable');
      const url=URL.createObjectURL(blob),link=document.createElement('a');
      const code=(paper.dataset.receiptCode||'receipt').replace(/[^A-Za-z0-9_-]/g,'_');
      link.href=url;link.download='Sauber-Receipt-'+code+'.png';
      document.body.append(link);link.click();link.remove();
      setTimeout(()=>URL.revokeObjectURL(url),5000);
      message(window.staffT('បានចាប់ផ្ដើមទាញយក ')+link.download);
    }catch{
      message(window.staffT('មិនអាចរក្សាទុករូបភាពបាន។ សូមសាកម្ដងទៀត ឬប្រើ Print ដើម្បីរក្សាទុកជា PDF។'),true);
    }finally{save.disabled=false;}
  });
})();
