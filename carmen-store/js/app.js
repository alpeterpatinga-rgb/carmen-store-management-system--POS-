
(() => {
  const $ = (s) => document.querySelector(s);
  window.carmenApi = async (action, body) => {
    const isForm = body instanceof FormData;
    const opts = {credentials:"include"};
    if(body !== undefined){
      opts.method="POST";
      opts.headers=isForm?{"X-CSRF-Token":window.CARMEN.csrf}:{"Content-Type":"application/json","X-CSRF-Token":window.CARMEN.csrf};
      opts.body=isForm?body:JSON.stringify(body);
    }
    const apiBase = "http://" + location.hostname + ":5000/api";
    let res; try { res = await fetch(apiBase + "?action=" + action, opts); } catch { throw new Error("Cannot reach the server."); }
    if (res.status === 401) { location.href = "login.php?next=store.php"; throw new Error("Please log in again."); }
    const data = await res.json().catch(() => ({error:"Unexpected server response."}));
    if (!res.ok || data.error) throw new Error(data.error || "Request failed.");
    return data;
  };
  const showMessage = (id, text, good=false) => { const el=$("#"+id); el.textContent=text; el.classList.toggle("success",good); };
  const fill = user => {
    const initial=(user.fullName||"U").trim().charAt(0).toUpperCase();
    $("#headerAvatar").textContent=initial; $("#headerUserName").textContent=user.fullName; $("#headerUserRole").textContent=user.role||"Staff";
    $("#profileAvatar").textContent=initial; $("#profileDisplayName").textContent=user.fullName;
    $("#profileDisplayEmail").textContent=user.email; $("#profileDisplayUsername").textContent=user.username;
    $("#profileRoleBadge").textContent=user.role||"Staff"; $("#profileCreatedAt").textContent=new Date(user.createdAt).toLocaleDateString("en-PH");
    $("#profileName").value=user.fullName; $("#profileUsername").value=user.username; $("#profileEmail").value=user.email;
    const greet=document.querySelector("#page-dashboard .page-intro h1"); if(greet) greet.textContent=`Good day, ${user.fullName.split(" ")[0]} 👋`;
  };
  fill(window.CARMEN.user);
  $("#profileForm").addEventListener("submit", async e => {
    e.preventDefault();
    try {
      const r = await carmenApi("profile_save", {fullName:$("#profileName").value.trim(), email:$("#profileEmail").value.trim(), password:$("#profileNewPassword").value, confirm:$("#profileConfirmPassword").value});
      window.CARMEN.user = r.user; fill(r.user);
      $("#profileNewPassword").value=""; $("#profileConfirmPassword").value="";
      showMessage("profileMessage","Profile updated successfully.",true);
    } catch (err) { showMessage("profileMessage", err.message); }
  });
  $("#headerProfile").addEventListener("click",()=>{document.querySelector('[data-page="profile"]').click();});
})();

(() => {
  "use strict";
  const $ = (s, root=document) => root.querySelector(s);
  const $$ = (s, root=document) => [...root.querySelectorAll(s)];
  const peso = n => "₱" + Number(n || 0).toLocaleString("en-PH",{minimumFractionDigits:2,maximumFractionDigits:2});
  const today = () => { const d = new Date(); return new Date(d - d.getTimezoneOffset()*60000).toISOString().slice(0,10); };
  const fmtDate = value => value ? new Date(value).toLocaleString("en-PH",{dateStyle:"medium",timeStyle:"short"}) : "—";
  const esc = value => String(value ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
  let db = {products:[],customers:[],sales:[],payments:[]}, cart = [], category = "All", paymentMode = "Cash", editingProductId = null, activeCustomerId = null, lastReceipt = null;
  async function refresh(){ db = await carmenApi("data"); renderAll(); }
  // Sends a change to the server, reloads the data, and shows a toast. Returns the response or null on error.
  async function run(action, body, okMsg){
    try { const r = await carmenApi(action, body); await refresh(); if(okMsg) notify(okMsg); return r; }
    catch(err){ notify(err.message); return null; }
  }
  function stockStatus(p){return p.stock<=0?"Out of Stock":p.stock<=p.min?"Low Stock":"In Stock";}
  function balanceFor(id){return db.sales.filter(s=>s.payment==="Credit"&&s.customerId===id).reduce((sum,s)=>sum+(s.balance??s.total),0);}
  function lastFor(id){return db.sales.filter(s=>s.customerId===id).sort((a,b)=>new Date(b.date)-new Date(a.date))[0]?.date;}
  function notify(msg){const t=$("#toast");t.textContent=msg;t.classList.add("show");clearTimeout(notify.timer);notify.timer=setTimeout(()=>t.classList.remove("show"),2600);}
  function showPage(page){$$(".page").forEach(p=>p.classList.toggle("active",p.id==="page-"+page));$$(".nav-link").forEach(b=>b.classList.toggle("active",b.dataset.page===page));$("#pageHeading").textContent=({dashboard:"Dashboard",pos:"POS / Cashier",inventory:"Inventory & Products",credit:"Customer Credit (Utang)",history:"Sales History & Reports",profile:"My Profile"})[page]||"Dashboard";$("#sidebar").classList.remove("open");renderAll();}
  function renderAll(){renderDashboard();renderProducts();renderCart();renderInventory();renderCustomers();renderHistory();renderCustomerSelect();}
  function renderDashboard(){
    const date=today(), salesToday=db.sales.filter(s=>s.date.slice(0,10)===date);
    $("#kpiSales").textContent=peso(salesToday.filter(s=>s.payment==="Cash").reduce((a,s)=>a+s.total,0));
    $("#kpiTransactions").textContent=salesToday.length;
    const low=db.products.filter(p=>p.stock<=p.min);$("#kpiLowStock").textContent=low.length;
    $("#kpiCredit").textContent=peso(db.customers.reduce((a,c)=>a+balanceFor(c.id),0));
    $("#recentTransactions").innerHTML=db.sales.slice().sort((a,b)=>new Date(b.date)-new Date(a.date)).slice(0,5).map(s=>`<tr><td class="receipt-id">${esc(s.id)}</td><td>${new Date(s.date).toLocaleTimeString("en-PH",{hour:"2-digit",minute:"2-digit"})}</td><td><span class="soft-badge ${s.payment==="Cash"?"green":"amber"}">${s.payment==="Cash"?"Cash":"Credit"}</span></td><td class="right amount">${peso(s.total)}</td></tr>`).join("")||`<tr><td colspan="4" class="no-data">No transactions yet.</td></tr>`;
    $("#lowStockBadge").textContent=low.length+" items";
    $("#lowStockList").innerHTML=low.slice(0,5).map(p=>`<div class="alert-item"><div class="item-symbol">${p.image?`<img src="${esc(p.image)}" alt="">`:(p.emoji||"📦")}</div><div class="alert-info"><b>${esc(p.name)}</b><small>${p.stock} left · Minimum ${p.min}</small></div><button class="mini-btn" data-restock="${p.id}">Restock</button></div>`).join("")||`<div class="empty-note">All products have enough stock. Great job!</div>`;
  }
  function renderProducts(){
    const q=$("#productSearch").value.trim().toLowerCase();
    const list=db.products.filter(p=>(category==="All"||p.category===category)&&(!q||p.name.toLowerCase().includes(q)||p.barcode.toLowerCase().includes(q)));
    $("#productCount").textContent=list.length+" products";
    $("#posProducts").innerHTML=list.map(p=>`<button class="product-card" data-add="${p.id}" ${p.stock<=0?"disabled":""}>${p.image?`<span class="product-emoji has-img"><img src="${esc(p.image)}" alt=""></span>`:`<span class="product-emoji">${p.emoji||"📦"}</span>`}<span class="product-name">${esc(p.name)}</span><span class="product-price">${peso(p.selling)}</span><span class="product-stock">${p.stock<=0?"Out of stock":p.stock+" in stock"}</span></button>`).join("")||`<div class="empty-note">No matching products found.</div>`;
  }
  function cartSubtotal(){return cart.reduce((a,c)=>a+c.price*c.qty,0)}
  function discount(){return Math.min(Math.max(0,Number($("#discountInput").value)||0),cartSubtotal())}
  function cartTotal(){return Math.max(0,cartSubtotal()-discount())}
  function renderCart(){
    $("#cartItemCount").textContent=cart.reduce((a,c)=>a+c.qty,0)+" items";
    $("#cartItems").innerHTML=cart.length?cart.map(c=>`<div class="cart-row"><div class="cart-product"><b>${esc(c.name)}</b><small>${peso(c.price)} each · ${peso(c.price*c.qty)}</small></div><div class="cart-controls"><button class="qty-btn" data-qty="${c.id}" data-delta="-1">−</button><span class="qty-number">${c.qty}</span><button class="qty-btn" data-qty="${c.id}" data-delta="1">+</button><button class="remove-btn" data-remove="${c.id}" title="Remove">×</button></div></div>`).join(""):`<div class="empty-state"><div class="empty-icon">🛒</div><b>Your cart is empty</b><span>Select products to begin.</span></div>`;
    $("#cartSubtotal").textContent=peso(cartSubtotal());$("#cartTotal").textContent=peso(cartTotal());updateChange();
  }
  function updateChange(){const tender=Number($("#cashTendered").value)||0;$("#changeDue").textContent=peso(Math.max(0,tender-cartTotal()));}
  function addToCart(id){const p=db.products.find(x=>x.id===id);if(!p||p.stock<=0)return notify("This product is out of stock.");const found=cart.find(x=>x.id===id);if(found){if(found.qty>=p.stock)return notify("Not enough stock available.");found.qty++;}else cart.push({id:p.id,name:p.name,price:Number(p.selling),qty:1});renderCart();}
  function renderInventory(){
    const list=filteredProducts();
    $("#inventoryCount").textContent=list.length+" products";
    $("#inventoryRows").innerHTML=list.map(p=>{const st=stockStatus(p);return `<tr><td class="receipt-id">${esc(p.id)}</td><td><div class="inv-name">${p.image?`<img class="inv-thumb" src="${esc(p.image)}" alt="">`:`<span class="inv-thumb inv-emoji">${esc(p.emoji||"📦")}</span>`}<b>${esc(p.name)}</b></div></td><td>${esc(p.category)}</td><td>${peso(p.cost)}</td><td class="amount">${peso(p.selling)}</td><td><b>${p.stock}</b> <span class="muted">/ min ${p.min}</span></td><td><span class="soft-badge ${st==="In Stock"?"green":st==="Low Stock"?"amber":"red"}">${st}</span></td><td><button class="action-btn admin-only" data-edit="${p.id}">Edit</button><button class="action-btn" data-restock="${p.id}">Restock</button></td></tr>`}).join("")||`<tr><td colspan="8" class="no-data">No products found.</td></tr>`;
  }
  function filteredProducts(){
    const q=$("#inventorySearch").value.trim().toLowerCase(), status=$("#stockFilter").value;
    return db.products.filter(p=>(!q||p.name.toLowerCase().includes(q)||p.id.toLowerCase().includes(q))&&(status==="All"||stockStatus(p)===status));
  }
  function renderCustomerSelect(){
    $("#creditCustomer").innerHTML=`<option value="">Choose a customer...</option>`+db.customers.map(c=>`<option value="${c.id}">${esc(c.name)} · ${peso(balanceFor(c.id))} owed</option>`).join("");
  }
  function renderCustomers(){
    const q=$("#customerSearch").value.trim().toLowerCase(), list=db.customers.filter(c=>(c.name+" "+c.phone).toLowerCase().includes(q));
    const total=db.customers.reduce((a,c)=>a+balanceFor(c.id),0), owing=db.customers.filter(c=>balanceFor(c.id)>0).length;
    $("#creditTotal").textContent=peso(total);$("#creditCustomers").textContent=owing;$("#customerCount").textContent=list.length+" customers";
    $("#customerRows").innerHTML=list.map(c=>{const bal=balanceFor(c.id);return `<tr><td><b>${esc(c.name)}</b><div class="muted">${esc(c.id)}</div></td><td>${esc(c.phone||"—")}</td><td class="amount">${peso(bal)}</td><td>${lastFor(c.id)?new Date(lastFor(c.id)).toLocaleDateString("en-PH"):"—"}</td><td><span class="soft-badge ${bal>0?"amber":"green"}">${bal>0?"Active":"Paid"}</span></td><td><button class="action-btn" data-customer="${c.id}">View / Pay</button></td></tr>`}).join("")||`<tr><td colspan="6" class="no-data">No customers found.</td></tr>`;
  }
  function filteredSales(){
    const from=$("#dateFrom").value,to=$("#dateTo").value,method=$("#paymentFilter").value;
    return db.sales.filter(s=>(!from||s.date.slice(0,10)>=from)&&(!to||s.date.slice(0,10)<=to)&&(method==="All"||s.payment===method)).sort((a,b)=>new Date(b.date)-new Date(a.date));
  }
  function renderHistory(){
    const list=filteredSales();$("#reportSales").textContent=peso(list.reduce((a,s)=>a+s.total,0));$("#reportCount").textContent=list.length;
    $("#historyRows").innerHTML=list.map(s=>`<tr><td class="receipt-id">${esc(s.id)}</td><td>${fmtDate(s.date)}</td><td>${esc(s.cashier||"Store staff")}</td><td><span class="soft-badge ${s.payment==="Cash"?"green":"amber"}">${s.payment}</span></td><td>${esc(s.customerName||"Walk-in Customer")}</td><td class="right amount">${peso(s.total)}</td><td><button class="action-btn" data-view-sale="${s.id}">Receipt</button></td></tr>`).join("")||`<tr><td colspan="7" class="no-data">No transactions match these filters.</td></tr>`;
    const quantities=new Map(db.products.map(p=>[p.id,{name:p.name,qty:0}]));
    list.forEach(s=>s.items.forEach(item=>{
      const key=item.productId||"name:"+item.name, row=quantities.get(key)||{name:item.name,qty:0};
      row.qty+=item.qty;quantities.set(key,row);
    }));
    const least=$("#productSalesFilter").value==="least";
    const products=[...quantities.values()].sort((a,b)=>(least?a.qty-b.qty:b.qty-a.qty)||a.name.localeCompare(b.name)).slice(0,10);
    $("#productSalesHeading").textContent=least?"Least-selling products":"Best-selling products";
    $("#productSalesRows").innerHTML=products.map(p=>`<tr><td>${esc(p.name)}</td><td><b>${p.qty}</b></td></tr>`).join("")||`<tr><td colspan="2" class="no-data">No products found.</td></tr>`;
  }
  function openForm(title,fields,values={},submitLabel="Save"){
    $("#modalTitle").textContent=title;$("#formSubmit").textContent=submitLabel;
    $("#formFields").innerHTML=fields.map(f=>`<div class="form-field ${f.full?"full":""}"><label for="field_${f.name}">${f.label}</label>${f.options?`<select id="field_${f.name}" name="${f.name}" ${f.required?"required":""}>${f.options.map(o=>`<option ${values[f.name]===o?"selected":""}>${o}</option>`).join("")}</select>`:`<input id="field_${f.name}" name="${f.name}" type="${f.type||"text"}" value="${esc(values[f.name]??"")}" ${f.required?"required":""} ${f.min!==undefined?`min="${f.min}"`:""} ${f.step?`step="${f.step}"`:""} placeholder="${f.placeholder||""}" ${f.accept?`accept="${f.accept}"`:""}>`}</div>`).join("");
    $("#formModal").classList.remove("hidden");
  }
  function productForm(p=null){
    editingProductId=p?.id||null;
    openForm(p?"Edit Product":"Add New Product",[
      {name:"name",label:"Product Name",required:true},{name:"category",label:"Category",options:["Beverages","Canned Goods","Snacks","Toiletries","Rice/Grains","Household","Other"]},
      {name:"cost",label:"Cost Price (₱)",type:"number",min:0,step:"0.01",required:true},{name:"selling",label:"Selling Price (₱)",type:"number",min:0,step:"0.01",required:true},
      {name:"stock",label:"Current Stock",type:"number",min:0,required:true},{name:"min",label:"Minimum Stock",type:"number",min:0,required:true},
      {name:"barcode",label:"Barcode (optional)"},{name:"emoji",label:"Product Icon / Emoji"},{name:"image",label:"Product Photo (optional, up to 2 MB)",type:"file",accept:"image/jpeg,image/png,image/gif,image/webp",full:true}
    ],p||{category:"Beverages",cost:0,selling:0,stock:0,min:5,emoji:"📦"},p?"Update Product":"Save Product");
  }
  function customerForm(){openForm("Add New Customer",[{name:"name",label:"Customer Name",required:true},{name:"phone",label:"Contact Number"}],{},"Save Customer");}
  function closeModal(id){$("#"+id).classList.add("hidden");}
  function openCustomer(id){
    activeCustomerId=id;const c=db.customers.find(x=>x.id===id);if(!c)return;
    const purchases=db.sales.filter(s=>s.customerId===id&&s.payment==="Credit");
    $("#detailTitle").textContent=c.name;
    const rows=purchases.map(s=>`<tr><td>${esc(s.id)}<div class="muted">${fmtDate(s.date)}</div></td><td>${s.items.map(i=>`${esc(i.name)} × ${i.qty}`).join("<br>")}</td><td>${peso(s.total)}</td><td class="amount">${peso(s.balance??s.total)}</td></tr>`).join("")||`<tr><td colspan="4" class="no-data">No credit purchases yet.</td></tr>`;
    $("#detailContent").innerHTML=`<div class="detail-summary"><div class="detail-box"><small>Current Balance</small><b>${peso(balanceFor(id))}</b></div><div class="detail-box"><small>Contact Number</small><b style="font-size:12px">${esc(c.phone||"—")}</b></div><div class="detail-box"><small>Account Status</small><b style="font-size:13px">${balanceFor(id)>0?"Active":"Paid"}</b></div></div><h3 style="font:800 13px Manrope">Credit Purchase Ledger</h3><div class="table-wrap"><table><thead><tr><th>Receipt / Date</th><th>Items</th><th>Original Total</th><th>Balance</th></tr></thead><tbody>${rows}</tbody></table></div><div class="detail-actions"><button class="btn btn-success" id="recordPayment" ${balanceFor(id)<=0?"disabled":""}>＋ Record Payment</button><span class="muted">Partial or full payment accepted</span></div>`;
    $("#detailModal").classList.remove("hidden");
  }
  function recordPayment(){
    const bal=balanceFor(activeCustomerId);if(bal<=0)return;
    const raw=prompt(`Current balance: ${peso(bal)}\nEnter payment amount (₱):`);if(raw===null)return;
    const amount=Number(raw);if(!Number.isFinite(amount)||amount<=0||amount>bal)return notify("Enter a valid amount up to "+peso(bal)+".");
    run("payment_create",{customerId:activeCustomerId,amount},"Payment recorded successfully.").then(r=>{if(r)openCustomer(activeCustomerId);});
  }
  async function completeSale(){
    if(!cart.length)return notify("Add at least one product to the cart.");
    const total=cartTotal();if(total<=0)return notify("Grand total must be greater than zero.");
    const customer=paymentMode==="Credit"?db.customers.find(c=>c.id===$("#creditCustomer").value):null;
    if(paymentMode==="Credit"&&!customer)return notify("Please select a registered customer.");
    const tender=Number($("#cashTendered").value)||0;
    if(paymentMode==="Cash"&&tender<total)return notify("Cash tendered is less than the grand total.");
    const btn=$("#completeSale");btn.disabled=true;
    const sale=await run("sale_create",{items:cart.map(c=>({id:c.id,qty:c.qty})),discount:discount(),payment:paymentMode,cashTendered:tender,customerId:customer?.id||null});
    btn.disabled=false;if(!sale)return;
    lastReceipt=sale;showReceipt(sale);cart=[];$("#discountInput").value=0;$("#cashTendered").value="";$("#creditCustomer").value="";renderAll();
  }
  function showReceipt(s){
    $("#receiptContent").innerHTML=`<img class="receipt-logo" src="assets/store-logo.png" alt=""><h2>CARMEN STORE</h2><p>STORE MANAGEMENT SYSTEM<br>Thank you for shopping with us!</p><div class="receipt-rule"></div><div>Receipt: ${esc(s.id)}</div><div>Date: ${fmtDate(s.date)}</div><div>Cashier: ${esc(s.cashier||"Store staff")}</div><div>Customer: ${esc(s.customerName)}</div><div class="receipt-rule"></div>${s.items.map(i=>`<div class="receipt-line"><span>${esc(i.name)} × ${i.qty}</span><b>${peso(i.price*i.qty)}</b></div>`).join("")}<div class="receipt-rule"></div><div class="receipt-line"><span>Subtotal</span><b>${peso(s.subtotal)}</b></div><div class="receipt-line"><span>Discount</span><b>${peso(s.discount)}</b></div><div class="receipt-line receipt-total"><span>TOTAL</span><b>${peso(s.total)}</b></div><div class="receipt-rule"></div><div class="receipt-line"><span>Payment</span><b>${s.payment==="Credit"?"STORE CREDIT":"CASH"}</b></div>${s.payment==="Cash"?`<div class="receipt-line"><span>Cash Tendered</span><b>${peso(s.cashTendered)}</b></div><div class="receipt-line"><span>Change</span><b>${peso(s.change)}</b></div>`:`<div class="receipt-line"><span>Balance Due</span><b>${peso(s.balance)}</b></div>`}<div class="receipt-rule"></div><p>*** PLEASE COME AGAIN! ***</p>`;
    $("#receiptModal").classList.remove("hidden");
  }
  function exportCSV(){
    const rows=filteredSales(), header=["Receipt ID","Date","Payment Method","Customer","Subtotal","Discount","Total","Cash Tendered","Change","Balance"];
    const data=[header,...rows.map(s=>[s.id,s.date,s.payment,s.customerName,s.subtotal,s.discount,s.total,s.cashTendered,s.change,s.balance??0])];
    const csv=data.map(r=>r.map(v=>`"${String(v??"").replace(/"/g,'""')}"`).join(",")).join("\r\n");
    const blob=new Blob([csv],{type:"text/csv;charset=utf-8;"}),url=URL.createObjectURL(blob),a=document.createElement("a");a.href=url;a.download=`carmen-store-sales-${today()}.csv`;a.click();URL.revokeObjectURL(url);notify("Sales CSV exported.");
  }
  function printWindow(title,content,headerDetails=""){
    const w=window.open("","_blank","width=900,height=750");if(!w)return notify("Please allow pop-ups to print.");
    const logoUrl=new URL("assets/store-logo.png",location.href).href;

    w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${esc(title)}</title><style>body{font:13px Arial,sans-serif;padding:30px;color:#222}.heading{text-align:center;margin-bottom:24px}.summary-logo{display:block;width:72px;height:72px;object-fit:cover;margin:0 auto 10px}h1{margin:0}.report-details{margin:8px auto 0;color:#555}.report-details span{display:inline-block;margin:0 8px}h2{font-size:17px;margin:26px 0 8px}p{color:#555}table{width:100%;border-collapse:collapse;margin:12px 0 24px}th,td{padding:8px;border-bottom:1px solid #ddd;text-align:left}th{font-size:11px;text-transform:uppercase}.r{text-align:right}@media print{body{padding:0}}</style></head><body><div class="heading"><img class="summary-logo" src="${logoUrl}" alt=""><h1>Carmen Store</h1><p>${esc(title)} · ${esc(new Date().toLocaleDateString("en-PH"))}</p>${headerDetails}</div>${content}</body></html>`);
    const logo=w.document.querySelector(".summary-logo");let printed=false;
    const startPrint=()=>{if(printed)return;printed=true;w.focus();w.print();};
    logo.onload=startPrint;logo.onerror=startPrint;w.document.close();if(logo.complete)startPrint();
  }
  function printReport(){
    const list=filteredSales(),cash=list.filter(s=>s.payment==="Cash").reduce((a,s)=>a+s.total,0),credit=list.filter(s=>s.payment==="Credit").reduce((a,s)=>a+s.total,0);
    const isCustom=$("#incomePeriod").value==="custom";
    const overallCash=isCustom?db.sales.filter(s=>s.payment==="Cash").reduce((a,s)=>a+s.total,0):0;
    const overallCredit=isCustom?db.sales.filter(s=>s.payment==="Credit").reduce((a,s)=>a+s.total,0):0;
    const from=$("#dateFrom").value||"All dates",to=$("#dateTo").value||"All dates";
    const saleRows=list.map(s=>`<tr><td>${esc(s.id)}</td><td>${esc(fmtDate(s.date))}</td><td>${esc(s.payment)}</td><td>${esc(s.customerName||"Walk-in Customer")}</td><td class="r">${peso(s.total)}</td></tr>`).join("");
    const products=[...$("#productSalesRows").querySelectorAll("tr")].filter(row=>!row.querySelector(".no-data")).map(row=>`<tr><td>${esc(row.cells[0].textContent)}</td><td>${esc(row.cells[1].textContent)}</td></tr>`).join("");
    const overallSection=isCustom?`<h2>Overall Income</h2><table><thead><tr><th>Cash Income</th><th>Credit Income</th><th class="r">Overall Income</th></tr></thead><tbody><tr><td>${peso(overallCash)}</td><td>${peso(overallCredit)}</td><td class="r"><b>${peso(overallCash+overallCredit)}</b></td></tr></tbody></table>`:"";
    const headerDetails=`<p class="report-details"><span>Dates: ${esc(from)} to ${esc(to)}</span><span>Payment: ${esc($("#paymentFilter").value)}</span><span>Product ranking: ${esc($("#productSalesHeading").textContent)}</span></p>`;
    const content=`${overallSection}<p>Transactions: ${list.length} · Cash income: ${peso(cash)} · Credit income: ${peso(credit)} · Total income: ${peso(cash+credit)}</p><h2>Sales</h2><table><thead><tr><th>Receipt</th><th>Date &amp; Time</th><th>Payment</th><th>Customer</th><th class="r">Total</th></tr></thead><tbody>${saleRows||'<tr><td colspan="5">No transactions match these filters.</td></tr>'}</tbody></table><h2>${esc($("#productSalesHeading").textContent)}</h2><table><thead><tr><th>Product</th><th>Quantity Sold</th></tr></thead><tbody>${products||'<tr><td colspan="2">No products found.</td></tr>'}</tbody></table>`;
    printWindow("Sales Report",content,headerDetails);
  }
  function printInventory(){
    const products=filteredProducts(),status=$("#stockFilter").value;
    const rows=products.map(p=>`<tr><td>${esc(p.id)}</td><td>${esc(p.name)}</td><td>${esc(p.category)}</td><td>${p.stock}</td><td>${esc(stockStatus(p))}</td></tr>`).join("");
    const content=`<p>Stock status: ${esc(status)} · Products: ${products.length}</p><table><thead><tr><th>Product ID</th><th>Product</th><th>Category</th><th>Current Stock</th><th>Status</th></tr></thead><tbody>${rows||'<tr><td colspan="5">No products match this filter.</td></tr>'}</tbody></table>`;
    printWindow("Inventory Stock Report",content);
  }
  function restock(id){
    const p=db.products.find(x=>x.id===id);if(!p)return;
    const qty=Number(prompt(`Restock ${p.name}\nCurrent stock: ${p.stock}\nEnter quantity to add:`));
    if(!Number.isInteger(qty)||qty<=0)return notify("Enter a valid whole-number quantity.");
    run("restock",{id,qty},`${p.name} restocked by ${qty}.`);
  }
  // Navigation and controls
  $$(".nav-link").forEach(b=>b.addEventListener("click",()=>showPage(b.dataset.page)));
  $$("[data-go]").forEach(b=>b.addEventListener("click",()=>showPage(b.dataset.go)));
  $("#menuToggle").addEventListener("click",()=>$("#sidebar").classList.toggle("open"));
  $("#categoryPills").addEventListener("click",e=>{const b=e.target.closest("[data-category]");if(!b)return;category=b.dataset.category;$$(".pill").forEach(x=>x.classList.toggle("active",x===b));renderProducts();});
  $("#productSearch").addEventListener("input",renderProducts);
  $("#posProducts").addEventListener("click",e=>{const b=e.target.closest("[data-add]");if(b)addToCart(b.dataset.add);});
  $("#cartItems").addEventListener("click",e=>{const q=e.target.closest("[data-qty]"),r=e.target.closest("[data-remove]");if(q){const item=cart.find(x=>x.id===q.dataset.qty),p=db.products.find(x=>x.id===q.dataset.qty);item.qty+=Number(q.dataset.delta);if(item.qty<=0)cart=cart.filter(x=>x.id!==item.id);else if(item.qty>p.stock){item.qty=p.stock;notify("Maximum available stock reached.");}renderCart();}if(r){cart=cart.filter(x=>x.id!==r.dataset.remove);renderCart();}});
  $("#clearCart").addEventListener("click",()=>{cart=[];renderCart();});
  $("#discountInput").addEventListener("input",renderCart);$("#cashTendered").addEventListener("input",updateChange);
  $$(".quick-amounts button").forEach(b=>b.addEventListener("click",()=>{$("#cashTendered").value=b.dataset.cash==="exact"?cartTotal():Number(b.dataset.cash);updateChange();}));
  $$(".payment-option").forEach(b=>b.addEventListener("click",()=>{paymentMode=b.dataset.payment;$$(".payment-option").forEach(x=>x.classList.toggle("active",x===b));$("#cashFields").classList.toggle("hidden",paymentMode!=="Cash");$("#creditFields").classList.toggle("hidden",paymentMode!=="Credit");}));
  $("#completeSale").addEventListener("click",completeSale);
  $("#addProductBtn").addEventListener("click",()=>productForm());
  $("#inventorySearch").addEventListener("input",renderInventory);$("#stockFilter").addEventListener("change",renderInventory);$("#printInventory").addEventListener("click",printInventory);
  $("#inventoryRows").addEventListener("click",e=>{const edit=e.target.closest("[data-edit]"),re=e.target.closest("[data-restock]");if(edit)productForm(db.products.find(p=>p.id===edit.dataset.edit));if(re)restock(re.dataset.restock);});
  $("#lowStockList").addEventListener("click",e=>{const b=e.target.closest("[data-restock]");if(b)restock(b.dataset.restock);});
  $("#dataForm").addEventListener("submit",async e=>{
    e.preventDefault();const v=Object.fromEntries(new FormData(e.currentTarget).entries());
    const isProduct=$("#modalTitle").textContent.includes("Product");
    const file=v.image instanceof File&&v.image.size?v.image:null;delete v.image;
    const done=isProduct?await run("product_save",{...v,id:editingProductId},editingProductId?"Product updated.":"Product added."):await run("customer_save",v,"Customer added.");
    if(done&&isProduct&&file){
      const fd=new FormData();fd.append("image",file);
      try{await carmenApi("product_image&id="+encodeURIComponent(done.id),fd);await refresh();}catch(err){notify("Product saved, but the photo was not: "+err.message);}
    }
    if(done)closeModal("formModal");
  });
  $("#addCustomerBtn").addEventListener("click",customerForm);$("#quickAddCustomer").addEventListener("click",customerForm);
  $("#customerSearch").addEventListener("input",renderCustomers);
  $("#customerRows").addEventListener("click",e=>{const b=e.target.closest("[data-customer]");if(b)openCustomer(b.dataset.customer);});
  $("#detailContent").addEventListener("click",e=>{if(e.target.id==="recordPayment")recordPayment();});
  function storeDateParts(date=new Date()){
    const parts=new Intl.DateTimeFormat("en-CA",{timeZone:"Asia/Manila",year:"numeric",month:"2-digit",day:"2-digit"}).formatToParts(date);
    const value=type=>Number(parts.find(part=>part.type===type).value);
    return {year:value("year"),month:value("month"),day:value("day")};
  }
  function formatDateInput(date){return date.toISOString().slice(0,10);}
  function setIncomePeriod(period){
    if(period==="custom")return;
    const today=storeDateParts(),todayUtc=new Date(Date.UTC(today.year,today.month-1,today.day));
    const start=new Date(todayUtc),end=new Date(todayUtc);
    if(period==="week"){start.setUTCDate(start.getUTCDate()-((todayUtc.getUTCDay()+6)%7));end.setUTCDate(start.getUTCDate()+6);}
    else if(period==="month"){start.setUTCDate(1);end.setUTCMonth(start.getUTCMonth()+1,0);}
    else if(period==="year"){start.setUTCMonth(0,1);end.setUTCMonth(11,31);}
    $("#dateFrom").value=formatDateInput(start);$("#dateTo").value=formatDateInput(end);renderHistory();
  }
  $("#incomePeriod").addEventListener("change",e=>setIncomePeriod(e.target.value));
  ["dateFrom","dateTo","paymentFilter","productSalesFilter"].forEach(id=>$("#"+id).addEventListener("change",()=>{if(id==="dateFrom"||id==="dateTo")$("#incomePeriod").value="custom";renderHistory();}));
  $("#resetFilters").addEventListener("click",()=>{$("#incomePeriod").value="custom";$("#dateFrom").value="";$("#dateTo").value="";$("#paymentFilter").value="All";$("#productSalesFilter").value="best";renderHistory();});
  $("#exportCsv").addEventListener("click",exportCSV);$("#printReport").addEventListener("click",printReport);
  $("#historyRows").addEventListener("click",e=>{const b=e.target.closest("[data-view-sale]");if(b){const s=db.sales.find(x=>x.id===b.dataset.viewSale);if(s)showReceipt(s);}});
  $("#printReceipt").addEventListener("click",()=>window.print());
  $$("[data-close]").forEach(b=>b.addEventListener("click",()=>closeModal(b.dataset.close)));
  $$(".modal-backdrop").forEach(m=>m.addEventListener("click",e=>{if(e.target===m)closeModal(m.id);}));
  $("#globalSearch").addEventListener("keydown",e=>{if(e.key==="Enter"){const q=e.target.value.trim();if(!q)return;showPage("inventory");$("#inventorySearch").value=q;renderInventory();}});
  function tick(){const d=new Date();$("#dateTime").textContent=d.toLocaleString("en-PH",{weekday:"short",month:"short",day:"numeric",hour:"2-digit",minute:"2-digit"});}
  tick();setInterval(tick,30000);refresh().catch(err=>notify(err.message));
})();