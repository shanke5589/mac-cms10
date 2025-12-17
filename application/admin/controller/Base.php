<?php
namespace app\index\controller;
use think\Controller;
use app\common\controller\All;
use ip_limit\IpLocationQuery;
class Base extends All
{
    var $_group;
    var $_user;

    public function __construct()
    {
        parent::__construct();
        
        $this->check_ip_limit();
        $this->check_site_status();
        $this->label_maccms();
        $this->check_browser_jump();
        $this->label_user();
    }

    protected function check_ip_limit()
    {
       
        // 获取IP限制配置
        $mainland_ip_limit = $GLOBALS['config']['site']['mainland_ip_limit'] ?? "0";

        // 如果为0，不限制，直接通过
        if ($mainland_ip_limit == "0") {
            return;
        }
        
        // 获取用户真实IP
        $user_ip = mac_get_client_ip();
        try {
            $ipQuery = new IpLocationQuery();
            $country_code = $ipQuery->queryProvince($user_ip);
            // 根据配置进行限制
            if ($mainland_ip_limit == "1") {
                // 只允许中国大陆IP
                if ($country_code === "") {
                    echo $this->fetch('public/close');
                    die;
                }
            } elseif ($mainland_ip_limit == "2") {
                // 不允许中国大陆IP
                if ($country_code !== "") {
                    echo $this->fetch('public/close');
                    die;
                }
            }
            
        } catch (\GeoIp2\Exception\AddressNotFoundException $e) {
            // 局域网IP或无效IP，直接通过
            return;
        } catch (\Exception $e) {
            // 其他异常
            return;
        }
    }

    public function _empty()
    {
        header("HTTP/1.0 404 Not Found");
        echo  '<script>setTimeout(function (){location.href="'.MAC_PATH.'";},'.(2000).');</script>';
        $msg = lang('page_not_found');
        abort(404,$msg);
        exit;
    }

    protected function check_show($aj=0)
    {
        if($GLOBALS['config']['app']['show'] ==0){
            echo $this->error(lang('show_close'));
            exit;
        }
        if($GLOBALS['config']['app']['show_verify'] ==1 && $aj==0){
            if(empty(session('show_verify'))){
                mac_no_cahche();
                $this->assign('type','show');
                echo $this->label_fetch('public/verify');
                exit;
            }
        }
    }

    protected function check_ajax()
    {
        if($GLOBALS['config']['app']['ajax_page'] ==0){
            echo $this->error(lang('ajax_close'));
            exit;
        }
    }

    protected function check_search($param,$aj=0)
    {
        if($GLOBALS['config']['app']['search'] ==0){
            echo $this->error(lang('search_close'));
            exit;
        }
        if($param['page']==1 && mac_get_time_span("last_searchtime") < $GLOBALS['config']['app']['search_timespan']){
            echo $this->error(lang('search_frequently')."".$GLOBALS['config']['app']['search_timespan']."".lang('seconds'));
            exit;
        }
        if($GLOBALS['config']['app']['search_verify'] ==1 && $aj ==0){
            if(empty(session('search_verify'))){
                mac_no_cahche();
                $this->assign('type','search');
                echo $this->label_fetch('public/verify');
                exit;
            }
        }
    }

    protected function check_site_status()
    {
        if ($GLOBALS['config']['site']['site_status'] == 0) {
            $this->assign('close_tip',$GLOBALS['config']['site']['site_close_tip']);
            echo $this->fetch('public/close');
            die;
        }
    }

    protected function check_browser_jump()
    {
        if (ENTRANCE=='index' && $GLOBALS['config']['app']['browser_junmp'] == 1) {
            $agent = $_SERVER['HTTP_USER_AGENT'];
            if(strpos($agent, 'QQ/')||strpos($agent, 'MicroMessenger')!==false){
                echo $this->fetch('public/browser');
                die;
            }
        }
    }
    protected function check_user_popedom($type_id,$popedom,$param=[],$flag='',$info=[],$trysee=0)
    {
        $user = $GLOBALS['user'];
        $group_ids_raw = (isset($user['group_id']) && $user['group_id']!=='') ? (string)$user['group_id'] : ((isset($user['group']['group_id']) && $user['group']['group_id']!=='') ? (string)$user['group']['group_id'] : '1');
        $group_ids = array_filter(array_map('trim', explode(',', $group_ids_raw)), function($v){ return $v !== ''; });
        $group_ids_int = array_map('intval', $group_ids);
        if (empty($group_ids_int)) { $group_ids_int = [1]; }
        $max_group_id = max($group_ids_int);

        $group_list = model('Group')->getCache();
        
        $res = false;
        $is_vip = false;
        $cookie_group_id = intval(cookie('group_id'));
        if($cookie_group_id >= 3){
            $is_vip = true;
        }
        foreach($group_ids_int as $group_id) {
            if(!isset($group_list[$group_id])) {
                continue;
            }
            $group = $group_list[$group_id];
            if($group_id >= 3){
                $is_vip = true;
            }
            if(strpos(','.$group['group_type'],','.$type_id.',')!==false && !empty($group['group_popedom'][$type_id][$popedom])){
                $res = true;
                break;
            }
        }
        
        $pre = $flag;
        $col = 'detail';
        if($flag=='play' || $flag=='down'){
            $pre = 'vod';
            $col = $flag;
        }

        if(in_array($pre,['art','vod','actor','website'])){
            $points = $info[$pre.'_points_'.$col];
            if($GLOBALS['config']['user'][$pre.'_points_type']=='1'){
                $points = $info[$pre.'_points'];
            }
        }

        if($GLOBALS['config']['user']['status']==0){

        }
        elseif($popedom==2){
            $has_permission = false;
            $has_trysee = false;
            if($max_group_id >= 3){ $has_permission = true; }
            foreach($group_ids as $group_id) {
                if(!isset($group_list[$group_id])) {
                    continue;
                }
                $group = $group_list[$group_id];
                if(!empty($group['group_popedom'][$type_id][2])) {
                    $has_permission = true;
                }
                if($trysee > 0) {
                    $has_trysee = true;
                }
            }

            // 修复：当具备访问权限时不应强制要求开启试看。只在同时缺少访问权限且未开启试看时拦截
            if(!($has_permission || $has_trysee)){
                return ['code'=>3001,'msg'=>lang('controller/no_popedom'),'trysee'=>0];
            }
            elseif($max_group_id<3 && $points>0){
                $mid = mac_get_mid($pre);
                $where=[];
                $where['ulog_mid'] = $mid;
                $where['ulog_type'] = 1;
                $where['ulog_rid'] = $param['id'];
                $where['ulog_sid'] = $param['page'];
                $where['ulog_nid'] = 0;
                $where['user_id'] = $user['user_id'];
                $where['ulog_points'] = $points;
                if($GLOBALS['config']['user'][$pre.'_points_type']=='1'){
                    $where['ulog_sid'] = 0;
                }
                $res = model('Ulog')->infoData($where);

                if($res['code'] > 1) {
                    return ['code'=>3003,'msg'=>lang('controller/pay_play_points',[$points]),'points'=>$points,'confirm'=>1,'trysee'=>0];
                }
            }
        }
        elseif($popedom==3){
            $has_permission = false;
            $has_trysee = false;
            if($max_group_id >= 3){
                $has_permission = true;
            }
            foreach($group_ids as $group_id) {
                if(!isset($group_list[$group_id])) {
                    continue;
                }
                $group = $group_list[$group_id];
                // 对于播放权限校验(popedom==3)，应检查权限位索引 3（播放），而非 5（试看）
                if(!empty($group['group_popedom'][$type_id][3])) {
                    $has_permission = true;
                }
                if($trysee > 0) {
                    $has_trysee = true;
                }
            }

            // 修复：当具备播放权限时不应强制要求开启试看。只在同时缺少播放权限且未开启试看时拦截
            if(!($has_permission || $has_trysee)){
                return ['code'=>3001,'msg'=>lang('controller/no_popedom'),'trysee'=>0];
            }
            elseif($max_group_id<3 && $points>0){
                $where=[];
                $where['ulog_mid'] = 1;
                $where['ulog_type'] = $flag=='play' ? 4 : 5;
                $where['ulog_rid'] = $param['id'];
                $where['ulog_sid'] = $param['sid'];
                $where['ulog_nid'] = $param['nid'];
                $where['user_id'] = $user['user_id'];
                $where['ulog_points'] = $points;
                if($GLOBALS['config']['user']['vod_points_type']=='1'){
                    $where['ulog_sid'] = 0;
                    $where['ulog_nid'] = 0;
                }
                $res = model('Ulog')->infoData($where);

                if($res['code'] > 1) {
                    return ['code'=>3003,'msg'=>lang('controller/pay_play_points',[$points]),'points'=>$points,'confirm'=>1,'trysee'=>0];
                }
            }
        }
        else{
            // 放宽：VIP用户全站通行（当具体分类未配置时，以VIP组身份放行）
            if($res===false && !$is_vip){ /* 若分类未勾选且非VIP则拦截；VIP放行 */
                return ['code'=>1001,'msg'=>lang('controller/no_popedom')];
            }
            if($popedom == 4){
                if($max_group_id==1 && $points>0){
                    return ['code'=>4001,'msg'=>lang('controller/charge_data'),'trysee'=>0];
                }
                elseif($max_group_id==2 && $points>0){
                    $where=[];
                    $where['ulog_mid'] = 1;
                    $where['ulog_type'] = $flag=='play' ? 4 : 5;
                    $where['ulog_rid'] = $param['id'];
                    $where['ulog_sid'] = $param['sid'];
                    $where['ulog_nid'] = $param['nid'];
                    $where['user_id'] = $user['user_id'];
                    $where['ulog_points'] = $points;
                    if($GLOBALS['config']['user']['vod_points_type']=='1'){
                        $where['ulog_sid'] = 0;
                        $where['ulog_nid'] = 0;
                    }
                    $res = model('Ulog')->infoData($where);

                    if($res['code'] > 1) {
                        return ['code'=>4003,'msg'=>lang('controller/pay_down_points',[$points]),'points'=>$points,'confirm'=>1,'trysee'=>0];
                    }
                }
            }
            elseif($popedom==5){
                $has_permission = false;
                $has_trysee = false;
                foreach($group_ids as $group_id) {
                    if(!isset($group_list[$group_id])) {
                        continue;
                    }
                    $group = $group_list[$group_id];
                    if(!empty($group['group_popedom'][$type_id][3])) {
                        $has_permission = true;
                    }
                    if(!empty($group['group_popedom'][$type_id][5])) {
                        $has_trysee = true;
                    }
                }

                if(!$has_permission && $has_trysee){
                    $where=[];
                    $where['ulog_mid'] = 1;
                    $where['ulog_type'] = $flag=='play' ? 4 : 5;
                    $where['ulog_rid'] = $param['id'];
                    $where['ulog_sid'] = $param['sid'];
                    $where['ulog_nid'] = $param['nid'];
                    $where['user_id'] = $user['user_id'];
                    $where['ulog_points'] = $points;
                    if($GLOBALS['config']['user']['vod_points_type']=='1'){
                        $where['ulog_sid'] = 0;
                        $where['ulog_nid'] = 0;
                    }
                    $res = model('Ulog')->infoData($where);

                    if(2 == 1) {

                    }
                    elseif($points>0 && $res['code'] == 1) {

                    }
                    elseif($max_group_id<=2 && $points <= intval($user['user_points'])){
                        return ['code'=>5001,'msg'=>lang('controller/try_see_end',[$points, $user['user_points']]),'trysee'=>$trysee];
                    }
                    elseif($max_group_id<3 && $points > intval($user['user_points'])){
                        return ['code'=>5002,'msg'=>lang('controller/not_enough_points',[$points,$user['user_points'] ]),'trysee'=>$trysee];
                    }
                }
            }
        }

        return ['code'=>1,'msg'=>lang('controller/popedom_ok')];
    }
}