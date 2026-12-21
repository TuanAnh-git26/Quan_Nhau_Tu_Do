<template>
  <span class="income-label" tabindex="0">
    Thu nhập khác
    <span class="income-hint" role="tooltip">Tổng các phiếu thu đã duyệt ngoài doanh thu bán hàng trong kỳ.</span>
  </span>
</template>

<style scoped>
.income-label { position:relative; cursor:help; text-decoration:underline dotted; text-underline-offset:4px; }
.income-hint {
  display:none; position:absolute; z-index:5; bottom:100%; left:0;
  width:min(216px, 56vw); padding:9px 12px; border-radius:8px;
  font-size:12px; line-height:1.5; font-weight:500; background:#15364b; color:white;
}
.income-label:is(:hover,:focus) .income-hint { display:block; }
</style>
