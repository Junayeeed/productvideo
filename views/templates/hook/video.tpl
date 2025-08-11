<div class="product-video">
  <div class="pv-frame">
    {$pv_embed nofilter}
  </div>
</div>

<style>
.product-video .pv-frame{
  position: relative;
  width: 100%;
  aspect-ratio: 1 / 1;  /* 1:1 square */
  background:#000;
  overflow:hidden;
}
.product-video .pv-frame .pv-video,
.product-video .pv-frame .pv-iframe{
  position:absolute;
  inset:0;
  width:100%;
  height:100%;
  object-fit:cover;      /* fill the square, crop as needed */
  border:0;
  display:block;
}
@supports not (aspect-ratio:1 / 1){
  .product-video .pv-frame{ padding-top:100%; }
  .product-video .pv-frame > *{ position:absolute; inset:0; }
}
</style>
