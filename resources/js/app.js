import Alpine from 'alpinejs';
window.Alpine = Alpine;
Alpine.data('partForm', (seed) => ({
  step: 1, busy: false, error: '', totalBytes: 0,
  header: seed.header,
  items: seed.items.length ? seed.items.map(item => ({...item, key: crypto.randomUUID()})) : [],
  init() { if (!this.items.length) this.add(); this.recalculate(); },
  add() { if(this.items.length >= 20) return; this.items.push({key:crypto.randomUUID(),unit_name:'',unit_type:'',qty:1,caption1:'Front View',caption2:'Side View',preview1:'',preview2:'',size1:0,size2:0,existing_id:'',remove2:false}); },
  remove(index) { if(this.items.length>1 && confirm('Hapus unit ini dari daftar?')) { for(const n of [1,2]) this.revoke(this.items[index]['preview'+n]); this.items.splice(index,1); this.recalculate(); } },
  revoke(url) { if(url?.startsWith('blob:')) URL.revokeObjectURL(url); },
  recalculate() { this.totalBytes = this.items.reduce((sum,item)=>sum+Number(item.size1||0)+Number(item.remove2?0:item.size2||0),0); },
  photo(event, item, slot) {
    const file = event.target.files[0]; if(!file) return;
    this.error=''; const other = this.totalBytes-Number(item['size'+slot]||0);
    if(!['image/jpeg','image/png','image/webp'].includes(file.type) || file.size>4*1024*1024 || other+file.size>10*1024*1024) {
      this.error='Gunakan JPEG, PNG, atau WebP. Maksimal 4 MB per foto dan 10 MB total.';
      event.target.value=''; item['preview'+slot]=item['original'+slot]||''; item['size'+slot]=item['originalSize'+slot]||0; this.recalculate(); return;
    }
    this.revoke(item['preview'+slot]); item['preview'+slot]=URL.createObjectURL(file); item['size'+slot]=file.size; item['remove'+slot]=false; this.recalculate();
  },
  clearPhoto(item,slot,index) {
    this.revoke(item['preview'+slot]); item['preview'+slot]=''; item['size'+slot]=0; item['remove'+slot]=true;
    const input=document.getElementById(`photo-${index}-${slot}`); if(input) input.value=''; this.recalculate();
  },
  validStep(step) {
    const pane=this.$refs['pane'+step];
    for(const input of pane.querySelectorAll('input,select,textarea')) if(!input.checkValidity()) { this.step=step; this.$nextTick(()=>input.reportValidity()); return false; }
    if(step===2 && this.items.some(item=>!item.preview1)) { this.error='Tambahkan foto pertama untuk setiap unit.'; this.step=2; return false; }
    return true;
  },
  next() { this.error=''; if(this.validStep(this.step)) {this.step++; window.scrollTo({top:100,behavior:'smooth'});} },
  submit(event) { if(this.busy) {event.preventDefault();return;} this.error=''; if(!this.validStep(1)||!this.validStep(2)) {event.preventDefault();return;} if(this.totalBytes>10*1024*1024) {event.preventDefault();this.error='Total foto maksimal 10 MB.';return;} this.busy=true; },
}));
Alpine.start();
