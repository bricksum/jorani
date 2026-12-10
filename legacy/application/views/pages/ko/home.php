<h1>휴가 및 초과 근무 관리 시스템</h1>

<p>Jorani에 오신 것을 환영합니다. 각 화면의 온라인 도움말 아이콘(<i class="mdi mdi-help-circle-outline"></i>)을 누르면
  사용 중인 기능의 문서를 볼 수 있습니다.</p>

<p>직원은 다음을 할 수 있습니다.</p>
<ul>
    <li><a href="<?php echo base_url();?>leaves/counters">휴가 잔여 일수</a> 확인</li>
    <li><a href="<?php echo base_url();?>leaves">내가 낸 휴가 신청 목록</a> 확인</li>
    <li><a href="<?php echo base_url();?>leaves/create">새 휴가</a> 신청</li>
</ul>

<br />

<p>다른 직원의 매니저는 다음을 할 수 있습니다.</p>
<ul>
    <li><a href="<?php echo base_url();?>requests">나에게 온 휴가 신청</a> 처리</li>
    <?php if ($this->config->item('disable_overtime') == FALSE) { ?>
    <li><a href="<?php echo base_url();?>overtime">나에게 온 초과 근무 신청</a> 처리</li>
    <?php } ?>
</ul>
