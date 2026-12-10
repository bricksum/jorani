<h1>접근 권한 없음</h1>

<p>이 작업을 수행할 권한이 없습니다.</p>

<?php if($this->session->flashdata('msg')){ ?>
<p>  
  <?php echo $this->session->flashdata('msg'); ?>
</p>
<?php } ?>
