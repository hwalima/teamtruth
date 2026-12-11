import{r as c,j as r}from"./ui-KsqjVDMd.js";import{Y as b,K as h,ap as _,p as v}from"./app-imBWRhNF.js";import{NewYork as g}from"./NewYork-_WLPKniq.js";import{Toronto as k}from"./Toronto-qly14oxn.js";import{Rio as T}from"./Rio-CEujRZVB.js";import{London as P}from"./London-PrHVIFRm.js";import{Istanbul as A}from"./Istanbul-CyFL3uqA.js";import{Mumbai as D}from"./Mumbai-DjJ5WR2X.js";import{HongKong as I}from"./HongKong-DDO9qmMj.js";import{Tokyo as L}from"./Tokyo-DyK2kfL4.js";import{Sydney as R}from"./Sydney-DSjD1QeV.js";import{Paris as C}from"./Paris-DSHoLd82.js";import{u as E}from"./usePdfDownload-GPfsFHh-.js";import{f as N}from"./currency-kzm_C5pv.js";import"./vendor-B1hewrmX.js";import"./utils-DBYZG17H.js";import"./QRCodeGenerator-BJrkCtjk.js";import"./html2canvas.esm-CBrSDip1.js";import"./jspdf.es.min-IXq1t4r3.js";function oo(){const{t:i}=b(),{invoice:e,invoiceSettings:o}=h().props,{logoDark:m}=_(),n=c.useRef(null),{downloadPDF:p}=E(),l=!1,u=(o==null?void 0:o.invoice_footer_title)||"",f=(o==null?void 0:o.invoice_footer_notes)||"",a=(o==null?void 0:o.invoice_template)||"london",d=(o==null?void 0:o.invoice_color)||"#3b82f6",x=o!=null&&o.invoice_logo&&o.invoice_logo.trim()!==""?o.invoice_logo:m,j=s=>N(s);c.useEffect(()=>{const s=setTimeout(()=>{w()},1500);return()=>clearTimeout(s)},[]);const w=async()=>{n.current&&(await p(n.current,`Invoice-${e.invoice_number}.pdf`),window.close())},t={invoice:e,color:d,showQr:l,invoiceUrl:route("invoices.payment",e.payment_token),footerTitle:u,footerNotes:f,remainingAmount:e.balance_due,formatAmount:j,t:i,companyLogo:x},y=()=>{switch(a==null?void 0:a.toLowerCase()){case"new_york":return r.jsx(g,{...t});case"toronto":return r.jsx(k,{...t});case"rio":return r.jsx(T,{...t});case"istanbul":return r.jsx(A,{...t});case"mumbai":return r.jsx(D,{...t});case"hong_kong":return r.jsx(I,{...t});case"tokyo":return r.jsx(L,{...t});case"sydney":return r.jsx(R,{...t});case"paris":return r.jsx(C,{...t});case"london":default:return r.jsx(P,{...t})}};return r.jsxs(r.Fragment,{children:[r.jsxs(v,{children:[r.jsx("title",{children:`${i("Invoice Preview")} - #${e.invoice_number}`}),r.jsx("style",{children:`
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
                `})]}),r.jsx("div",{className:"min-h-screen py-10 px-4 flex justify-center bg-gray-100",children:r.jsx("div",{ref:n,className:"print-area w-full max-w-[900px] bg-white p-10 shadow-lg rounded-xl border border-gray-200 transition-all duration-200",children:y()})})]})}export{oo as default};
