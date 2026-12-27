(function () {
  const previous = window.onload;
  window.onload = function () {
    new Vue({
      components: {comConfig, comPagination},
      data() {
        return {
          report: {rows: [], hours: 0}, page: 1, limit: 10, tab: 'all', query: '',
          scanning: false, saving: false, loading: false, error: '', selected: null,
          settings: false, draft: 0, done: 0,
          labels: {all:'全部', block:'购买受阻', warn:'建议复查', unknown:'未核实', ok:'检查通过'},
          themes: {block:'danger',warn:'warning',unknown:'default',ok:'success'},
          columns: [{colKey:'name',title:'商品',minWidth:205},{colKey:'level',title:'巡检结果',width:130},
            {colKey:'issues',title:'检查摘要',minWidth:210},{colKey:'action',title:'操作',width:106}]
        };
      },
      computed: {
        busy() { return this.loading || this.scanning || this.saving; },
        canScan() { return this.$checkPermission('auth_six_product_check_scan'); },
        canPlan() { return this.$checkPermission('auth_six_product_check_schedule'); },
        canEdit() { return this.$checkPermission('auth_product_detail_basic_info_view'); },
        last() {
          if (!this.report.finished) return '尚未巡检';
          return (this.report.source==='cron'?'定时':'手动')+'巡检 · '+new Date(this.report.finished*1000).toLocaleString('zh-CN',{hour12:false});
        },
        plan() { return this.report.hours?'每 '+this.report.hours+' 小时巡检':'定时巡检已关闭'; },
        tabs() {
          return Object.keys(this.labels).map(key=>({key,name:this.labels[key],
            count:this.report.rows.filter(r=>key==='all'||r.level===key).length}));
        },
        filtered() {
          const q=String(this.query||'').toLowerCase().trim();
          return this.report.rows.filter(r=>(this.tab==='all'||this.tab===r.level) &&
            [r.name,'#'+r.id,this.moduleName(r.module),...r.issues.map(i=>i.title+' '+i.reason)].join(' ').toLowerCase().includes(q));
        },
        visible() { return this.filtered.slice((this.page-1)*this.limit,this.page*this.limit); }
      },
      methods: {
        productUrl(id) { return location.origin + "/" + location.pathname.split("/")[1] + "/product_detail.htm?id=" + id; },
        moduleName(key) { return ({mf_cloud:'魔方云',mf_dcim:'魔方 DCIM',idcsmart_common:'通用商品',other:'其他模块',upstream:'上游代理'})[key]||(key?'其他模块':'未识别接口'); },
        paginate({current,pageSize}) { this.page=current; this.limit=pageSize; },
        async request(path,payload) {
          const url='/six_product_check/'+path;
          let response;
          try {
            response=payload?await Axios.post(url,payload):await Axios.get(url);
          } catch (error) {
            // V10 rejects business errors with the Axios response itself.
            const body=error && (error.data || (error.response && error.response.data));
            throw new Error((body && body.msg) || '请求未完成，请检查网络后重试');
          }
          const result=response.data||{};
          if (Number(result.status)!==200) throw new Error(result.msg||'请求失败，请重试');
          return result.data;
        },
        async load() {
          this.error=''; this.loading=true;
          try {
            const result=await this.request('report');
            const order=['block','warn','unknown','ok'];
            result.rows.sort((a,b)=>order.indexOf(a.level)-order.indexOf(b.level)||a.id-b.id);
            this.report=result;
            this.page=Math.min(this.page,Math.max(1,Math.ceil(this.filtered.length/this.limit)));
          } catch (e) { this.error=e.message||'读取失败，请刷新报告'; }
          finally { this.loading=false; }
        },
        async scan() {
          if (this.busy) return;
          this.scanning=true; this.done=0; this.error='';
          try {
            let resume='';
            do {
              const result=await this.request('scan',{resume});
              this.done=result.done; resume=result.resume;
            } while (resume);
            await this.load();
            if (!this.error) this.$message.success('巡检完成，共 '+this.done+' 件商品');
          } catch (e) { this.error='巡检中断，请刷新报告后重试。'+(e.message||''); }
          finally { this.scanning=false; }
        },
        async save() {
          if (this.busy) return;
          this.saving=true;
          try {
            await this.request('schedule',{hours:this.draft});
            this.settings=false;
            await this.load();
            if (!this.error) this.$message.success('设置已保存');
            else this.error='设置已保存，但报告暂时无法刷新。'+this.error;
          } catch (e) { this.$message.error(e.message||'保存失败，请重试'); }
          finally { this.saving=false; }
        }
      },
      mounted() { this.load(); }
    }).$mount('#content');
    if (typeof previous==='function') previous();
  };
})();
