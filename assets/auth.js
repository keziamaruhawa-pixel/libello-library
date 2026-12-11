(function(){
  var $=function(s,r){return (r||document).querySelector(s)}, $$=function(s,r){return Array.prototype.slice.call((r||document).querySelectorAll(s))};
  var reduce=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* floating petals */
  var stage=$('.stage');
  if(stage&&!reduce){
    for(var i=0;i<14;i++){
      var p=document.createElement('i');p.className='petal';
      p.style.left=(Math.random()*100)+'%';
      p.style.animationDuration=(9+Math.random()*10)+'s';
      p.style.animationDelay=(-Math.random()*14)+'s';
      p.style.transform='scale('+(.6+Math.random()*.9)+')';
      stage.appendChild(p);
    }
    /* cursor glow */
    var g=document.createElement('div');g.className='glow';stage.appendChild(g);
    stage.addEventListener('mousemove',function(e){var r=stage.getBoundingClientRect();g.style.left=(e.clientX-r.left)+'px';g.style.top=(e.clientY-r.top)+'px'});
  }

  /* rotating quotes */
  var qs=[["A room without books is like a body without a soul.","Cicero"],
          ["A reader lives a thousand lives before he dies.","George R. R. Martin"],
          ["Books are a uniquely portable magic.","Stephen King"],
          ["So many books, so little time.","Frank Zappa"]];
  var q=$('.quote'), dots=$('.dots'), qi=0, timer;
  function show(n){
    qi=n; q.classList.add('out');
    setTimeout(function(){
      q.innerHTML='“'+qs[n][0]+'”<cite>— '+qs[n][1]+'</cite>';
      q.classList.remove('out');
      $$('i',dots).forEach(function(d,k){d.classList.toggle('on',k===n)});
    },450);
  }
  if(q&&dots){
    qs.forEach(function(_,k){var d=document.createElement('i');d.onclick=function(){show(k);reset()};dots.appendChild(d)});
    q.innerHTML='“'+qs[0][0]+'”<cite>— '+qs[0][1]+'</cite>'; dots.children[0].classList.add('on');
    function reset(){clearInterval(timer);timer=setInterval(function(){show((qi+1)%qs.length)},6000)}
    reset();
  }

  /* shelf: click pulls a book out */
  $$('.book').forEach(function(b){b.addEventListener('click',function(){
    var was=b.classList.contains('pulled');
    $$('.book.pulled').forEach(function(x){x.classList.remove('pulled')});
    if(!was)b.classList.add('pulled');
  })});

  /* show / hide password */
  $$('.eye').forEach(function(btn){btn.addEventListener('click',function(){
    var inp=$('input',btn.parentNode), on=inp.type==='password';
    inp.type=on?'text':'password';
    btn.setAttribute('aria-label',on?'Hide password':'Show password');
    btn.innerHTML=on?'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 3l18 18M10.6 6.1A10.9 10.9 0 0112 6c5 0 9 4 10 6a13 13 0 01-3.2 3.9M6.6 6.7C4.4 8.1 2.9 10.3 2 12c1 2 5 6 10 6 1.5 0 2.9-.3 4.1-.8"/></svg>':
      '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  })});

  /* caps lock hint */
  $$('input[type=password]').forEach(function(inp){
    inp.addEventListener('keyup',function(e){var hint=inp.parentNode.nextElementSibling; if(hint&&hint.classList.contains('hint')&&e.getModifierState)hint.classList.toggle('show',e.getModifierState('CapsLock'))});
  });

  /* password strength (register) */
  var pw=$('#pw'), bar=$('.strength i');
  if(pw&&bar){pw.addEventListener('input',function(){
    var v=pw.value,s=0; if(v.length>=6)s++; if(v.length>=10)s++; if(/[A-Z]/.test(v)&&/[a-z]/.test(v))s++; if(/\d/.test(v)&&/[^A-Za-z0-9]/.test(v))s++;
    bar.style.width=(v?Math.max(1,s)*25:0)+'%'; bar.style.background=['#A33550','#A33550','#886945','#525844','#525844'][s];
  })}
  var pw2=$('#pw2');
  if(pw&&pw2){var chk=function(){pw2.setCustomValidity(pw2.value&&pw2.value!==pw.value?'Passwords do not match':'')};pw.addEventListener('input',chk);pw2.addEventListener('input',chk)}

  /* ripple + loading state */
  var btn=$('.btn');
  if(btn){
    btn.addEventListener('click',function(e){
      var r=btn.getBoundingClientRect(),s=Math.max(r.width,r.height),sp=document.createElement('span');
      sp.className='rip';sp.style.cssText='width:'+s+'px;height:'+s+'px;left:'+(e.clientX-r.left-s/2)+'px;top:'+(e.clientY-r.top-s/2)+'px';
      btn.appendChild(sp);setTimeout(function(){sp.remove()},600);
    });
    var f=btn.closest('form');
    f.addEventListener('submit',function(){ if(f.checkValidity()){btn.classList.add('loading');btn.firstChild.nodeValue=btn.dataset.loading||'Please wait…';} });
  }
  window.addEventListener('pageshow',function(){if(btn){btn.classList.remove('loading');btn.firstChild.nodeValue=btn.dataset.label||btn.firstChild.nodeValue}});
})();
