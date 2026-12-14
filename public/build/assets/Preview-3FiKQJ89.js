import{r as c,j as r}from"./ui-KsqjVDMd.js";import{V as b,K as h,ao as _,v}from"./app-BfS_cpdK.js";import{NewYork as g}from"./NewYork-Ci3QU-7W.js";import{Toronto as k}from"./Toronto-D3MHBGwO.js";import{Rio as T}from"./Rio-CB_POQ0W.js";import{London as P}from"./London-CAcN6jM1.js";import{Istanbul as A}from"./Istanbul-0lqVZ0Xg.js";import{Mumbai as D}from"./Mumbai-EPvSGauo.js";import{HongKong as I}from"./HongKong-D9YUU3EJ.js";import{Tokyo as L}from"./Tokyo-B8ML_qNa.js";import{Sydney as R}from"./Sydney-CORw-Kyz.js";import{Paris as C}from"./Paris-D3rC2V02.js";import{u as E}from"./usePdfDownload-Zyp3wjQg.js";import{f as N}from"./currency-kzm_C5pv.js";import"./vendor-B1hewrmX.js";import"./utils-DBYZG17H.js";import"./QRCodeGenerator-DZ0OMBZh.js";import"./browser-C-yJtMU3.js";import"./html2canvas.esm-CBrSDip1.js";import"./jspdf.es.min-DUc-sahZ.js";function ro(){const{t:i}=b(),{invoice:e,invoiceSettings:o}=h().props,{logoDark:m}=_(),n=c.useRef(null),{downloadPDF:l}=E(),p=!1,u=(o==null?void 0:o.invoice_footer_title)||"",f=(o==null?void 0:o.invoice_footer_notes)||"",a=(o==null?void 0:o.invoice_template)||"london",d=(o==null?void 0:o.invoice_color)||"#3b82f6",x=o!=null&&o.invoice_logo&&o.invoice_logo.trim()!==""?o.invoice_logo:m,j=s=>N(s);c.useEffect(()=>{const s=setTimeout(()=>{w()},1500);return()=>clearTimeout(s)},[]);const w=async()=>{n.current&&(await l(n.current,`Invoice-${e.invoice_number}.pdf`),window.close())},t={invoice:e,color:d,showQr:p,invoiceUrl:route("invoices.payment",e.payment_token),footerTitle:u,footerNotes:f,remainingAmount:e.balance_due,formatAmount:j,t:i,companyLogo:x},y=()=>{switch(a==null?void 0:a.toLowerCase()){case"new_york":return r.jsx(g,{...t});case"toronto":return r.jsx(k,{...t});case"rio":return r.jsx(T,{...t});case"istanbul":return r.jsx(A,{...t});case"mumbai":return r.jsx(D,{...t});case"hong_kong":return r.jsx(I,{...t});case"tokyo":return r.jsx(L,{...t});case"sydney":return r.jsx(R,{...t});case"paris":return r.jsx(C,{...t});case"london":default:return r.jsx(P,{...t})}};return r.jsxs(r.Fragment,{children:[r.jsxs(v,{children:[r.jsx("title",{children:`${i("Invoice Preview")} - #${e.invoice_number}`}),r.jsx("style",{children:`
                    body {
                        background-color: #f3f4f6;
                    }
                    @media print {
                        body {
                            background-color: #ffffff;
                            print-color-adjust: exact;
                            -webkit-print-color-adjust: exact;
                        }
                        .no-print {
                            display: none !important;
                        }
                        .print-area {
                            box-shadow: none !important;
                            padding: 0 !important;
                            margin: 0 !important;
                            width: 100% !important;
                        }
                    }
                `})]}),r.jsx("div",{className:"min-h-screen py-10 px-4 flex justify-center bg-gray-100",children:r.jsx("div",{ref:n,className:"print-area w-full max-w-[900px] bg-white p-10 shadow-lg rounded-xl border border-gray-200 transition-all duration-200",children:y()})})]})}export{ro as default};
