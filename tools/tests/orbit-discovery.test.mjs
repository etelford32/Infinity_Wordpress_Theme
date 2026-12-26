// Run with node --test tools/tests/orbit-discovery.test.mjs from a full checkout.
import { test } from "node:test";
import assert from "node:assert/strict";
import { existsSync, readFileSync } from "node:fs";
import vm from "node:vm";
const source = new URL("../../assets/orbit/discovery.js", import.meta.url);
const local = {skip: !existsSync(source)};

function booth(query="", hostname="elliottelford.com", infinityAutomated=false) {
  const log = [];
  const make = () => {
    const callbacks = {};
    return {
      addEventListener: (key,f) => {callbacks[key] = f;},
      fire: (name, e={}) => callbacks[name]?.(e),
    };
  };
  const window = {...make(), infinityAutomated, gtag:(...args)=>log.push(args)};
  let active = "";
  const paths = {...make(),querySelector:()=>({dataset:{read:active}})};
  const links = ["a","b","c"].map((slug,i)=>({
    ...make(),href:"https://elliottelford.com/"+slug+"/",hidden:i===2,
    closest(){return this;}
  }));
  const picks = {querySelectorAll:()=>links};
  const input = make();
  const document = {...make(), getElementById:id=>id==="picks"?picks:input,
    querySelector:q=>q===".paths"?paths:null, visibilityState:"visible"};
  let instance;
  class IntersectionObserver {
    constructor(callback) {this.on=callback; instance=this;}
    disconnect(){}
    observe(){}
  }
  window.IntersectionObserver = IntersectionObserver;
  vm.runInNewContext(readFileSync(source,"utf8"),{window,document,location:{hostname,search:query},URL,URLSearchParams,IntersectionObserver});
  function expose(link,ratio=1) {instance.on([{target:link,isIntersecting:!!ratio,intersectionRatio:ratio}],instance);}
  function choose(topic) {active=topic;paths.fire("click",{target:{closest:()=>true}});}
  return {window,document,links,log,input,expose,choose,events:name=>log.filter(r=>r[1]===name).map(r=>r[2])};
}

test("Half visibility, missing tag, return from background, duplicate marks and middle clicks", local,()=>{
  const s=booth(), [a,b,c]=s.links;
  s.expose(a,.49);
  s.expose(c);
  assert.equal(s.log.length,0);
  const tag=s.window.gtag;
  s.window.gtag=undefined;
  s.expose(a,.5);
  s.window.gtag=tag;
  s.document.visibilityState="hidden";
  s.window.fire("load");
  assert.equal(s.log.length,0);
  s.document.visibilityState="visible";
  s.document.fire("visibilitychange");
  s.expose(a);
  a.fire("click");a.fire("click");b.fire("auxclick",{button:2});b.fire("auxclick",{button:1});
  assert.equal(s.events("home_writing_reach").length,1);
  assert.deepEqual(s.events("home_article_view").map(x=>x.content_id),["a","b"]);
  assert.deepEqual(s.events("home_article_click").map(x=>x.content_group),["featured/1","featured/2"]);
  assert.equal(s.events("home_article_view")[0].content_type,"orbit_normal");
});
test("Topic changes create a separate exposure, no query text, test and automation isolated", local,()=>{
  const s=booth(), [a,b,c]=s.links;
  s.expose(b);
  a.hidden=true; c.hidden=false;
  s.choose("Anatomy");s.expose(b);s.expose(c);
  s.input.fire("input",{target:{value:"private text"}});
  s.input.fire("input",{target:{value:"private text 2"}});
  assert.deepEqual(s.events("home_article_view").map(x=>x.content_group),["featured/2","Anatomy/1","Anatomy/2"]);
  assert.equal(s.events("home_archive_search").length,1);
  assert.doesNotMatch(JSON.stringify(s.log),/private text/);
  const robot=booth("", "elliottelford.com", true);robot.expose(robot.links[0]);
  assert.equal(robot.events("home_article_view")[0].content_type,"orbit_automated");
  const qa=booth("?orbit_check=1");qa.expose(qa.links[0]);qa.links[0].fire("click");
  for (const name of ["home_article_click","home_article_view"]) {
    assert.equal(qa.events(name)[0].page_title,"Homepage article check");
    assert.equal(qa.events(name)[0].content_type,"orbit_check");
  }
  const sandbox=booth("","localhost");sandbox.links[0].fire("click");assert.equal(sandbox.log.length,0);
});
