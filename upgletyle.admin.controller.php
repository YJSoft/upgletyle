<?php
    /**
     * @class  upgletyleAdminController
     * @author UPGLE (admin@upgle.com)
     * @brief  upgletyle module admin controller class
     **/

    class upgletyleAdminController extends upgletyle {

        /**
         * @brief Initialization
         **/
        private $created_site = 0;
        private $created_blog = 0;

        function init() {
            if(strpos((string)$this->act,'procUpgletyleAdmin') === 0 && !VirtualSite::administrator(true))
                return $this->stop('msg_is_not_administrator');
        }

        /**
         * @brief Upgletyle Admin Create
         **/
        function procUpgletyleAdminCreate() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_not_permitted');
            $oModuleModel = &getModel('module');

            $user_id = Context::get('user_id');
			if(!$user_id) return new BaseObject(-1,'msg_invalid_request');

            $access_type = Context::get('access_type');
            $domain = preg_replace('/^(http|https):\/\//i','', trim(Context::get('domain')));
            $vid = trim(Context::get('site_id'));

			if($access_type == 'local') $domain = 0;
			elseif($access_type == 'vid') $domain = $vid;
			if($access_type != 'local' && !$domain) return new BaseObject(-1,'msg_invalid_request');


            $tmp_user_id_list = explode(',',$user_id);
            $user_id_list = array();
            foreach($tmp_user_id_list as $k => $v){
                $v = trim($v);
                if($v) $user_id_list[] = $v;
            }

            if(count($user_id_list)==0) return new BaseObject(-1,'msg_invalid_request');


            $output = $this->insertUpgletyle($domain, $user_id_list);
            if(!$output->toBool()) return $output;

            $this->add('module_srl', $output->get('module_srl'));
            $this->setMessage('msg_create_upgletyle');
        }

        function insertUpgletyle($domain, $user_id_list, $settings = null) {
            $guard = VirtualSite::lockNames();
            if(!$guard->toBool()) return $guard;
            $db = DB::getInstance();
            $db->begin();
            $this->created_site = 0;
            $this->created_blog = 0;
            $r = $this->createBlog($domain, $user_id_list, $settings);
            if(!$r->toBool()) {
                $db->rollback();
                VirtualSite::clearCache();
                if($this->created_blog && getModel('module')->getModuleInfoByModuleSrl($this->created_blog))
                    getController('module')->onlyDeleteModule($this->created_blog);
                if($this->created_site) {
                    require_once _XE_PATH_.'modules/module/VirtualSiteManager.php';
                    $partial = VirtualSiteManager::detail($this->created_site);
                    if($partial && in_array($partial->owner,array('ordinary','upgletyle'),true))
                        VirtualSiteManager::remove($partial->site_srl,$partial->owner,$partial->revision);
                }
                return $r;
            }
            $db->commit();
            VirtualSite::clearCache();
            return $r;
        }

        private function createBlog($domain, $user_id_list, $settings) {
            $upgletyle = new stdClass();
            $site = new stdClass();
            $args = new stdClass();
            $obj = new stdClass();
            $doc = new stdClass();
            if(!is_array($user_id_list)) $user_id_list = array($user_id_list);

            $oAddonAdminController = &getAdminController('addon');
            $oMemberModel = &getModel('member');
            $oModuleModel = &getModel('module');
            $oModuleController = &getController('module');
            $oRssAdminController = &getAdminController('rss');
            $oUpgletyleModel = &getModel('upgletyle');
            $oUpgletyleController = &getController('upgletyle');
            $oDocumentController = &getController('document');
			
            $memberConfig = $oMemberModel->getMemberConfig();
            if(empty($user_id_list)) return new BaseObject(-1, 'msg_not_user');
            $member_srl = $memberConfig->identifier === 'email_address'
                ? $oMemberModel->getMemberSrlByEmailAddress($user_id_list[0])
                : $oMemberModel->getMemberSrlByUserID($user_id_list[0]);
            if(!$member_srl) return new BaseObject(-1,'msg_not_user');
            $member_info = $oMemberModel->getMemberInfoByMemberSrl($member_srl);

			$site_srl = 0;
			if($domain)
			{

				$output = $oModuleController->insertSite($domain, 0);
				if(!$output->toBool()) return $output;
				$site_srl = $output->get('site_srl');
            $this->created_site = $site_srl;
			}

			//insert a upgletyle module
            $upgletyle->site_srl = $site_srl;
            $upgletyle->mid = $this->upgletyle_mid;
            $upgletyle->module = 'upgletyle';
            $upgletyle->module_srl = getNextSequence();
            $upgletyle->skin = (!empty($settings->skin)) ? $settings->skin : $this->skin;
            $upgletyle->browser_title = (!empty($settings->title)) ? $settings->title : sprintf("%s's Upgletyle", $member_info->nick_name);

            $output = $oModuleController->insertModule($upgletyle);
            if(!$output->toBool()) return $output;


			$module_srl = $upgletyle->module_srl;
            $this->created_blog = $module_srl;

			if($site_srl) {
                $site = (object)array('site_srl'=>$site_srl,'index_module_srl'=>$module_srl);
                $output = $oModuleController->updateSite($site);
                if(!$output->toBool()) return $output;
                $output = $oModuleController->insertSiteAdmin($site_srl, $user_id_list);
                if(!$output->toBool()) return $output;
            }

            $args->upgletyle_title = $upgletyle->browser_title;
            $args->module_srl = $module_srl;
            $args->member_srl = $member_srl;
            $args->post_style = $this->post_style;
            $args->post_list_count = $this->post_list_count;
            $args->comment_list_count = $this->comment_list_count;
            $args->guestbook_list_count = $this->guestbook_list_count;
            $args->input_email = $this->input_email;//'R'; // Y, N
            $args->input_website = $this->input_website;//'R'; // Y, N
            $args->post_editor_skin = $oUpgletyleModel->resolvePostEditorSkin($this->post_editor_skin);
            $args->post_use_prefix = $this->post_use_prefix;
            $args->post_use_suffix = $this->post_use_suffix;
            $args->comment_editor_skin = 'xpresseditor';
            $args->comment_editor_colorset = 'white';
            $args->guestbook_editor_skin = 'xpresseditor';
            $args->guestbook_editor_colorset = 'white';
            $args->timezone = $GLOBALS['_time_zone'];
            $output = executeQuery('upgletyle.insertUpgletyle', $args);
            if(!$output->toBool()) return $output;

            $oUpgletyleController->updateUpgletyleCommentEditor($module_srl, $args->comment_editor_skin, $args->comment_editor_colorset);

            $output = $oRssAdminController->setRssModuleConfig($module_srl, 'Y', 'Y');
            if(!$output->toBool()) return $output;

            if($site_srl)
            {
                foreach(array('autolink', 'counter', 'member_communication', 'member_extra_info', 'mobile', 'smartphone', 'referer', 'resize_image', 'blogapi') as $addon)
                {
                    if(!is_dir(_XE_PATH_.'addons/'.$addon)) continue;
                    $oAddonAdminController->doInsert($addon, $site_srl);
                    $oAddonAdminController->doActivate($addon, $site_srl);
                }
                $oAddonAdminController->makeCacheFile($site_srl);
            }

            $oEditorController = &getAdminController('editor');
            if($site_srl)
            {
                foreach(array('colorpicker_text', 'colorpicker_bg', 'emoticon', 'url_link', 'image_link', 'multimedia_link', 'quotation', 'table_maker', 'poll_maker', 'image_gallery') as $component)
                {
                    if(is_dir(_XE_PATH_.'modules/editor/components/'.$component))
                        $oEditorController->insertComponent($component, true, $site_srl);
                }
            }

            // set category
            $obj->module_srl = $module_srl;
            $obj->title = Context::getLang('init_category_title');
            $oDocumentController->insertCategory($obj);

            foreach($user_id_list as $k => $v){
                $output = $oModuleController->insertAdminId($module_srl, $v);
                if(!$output->toBool()) return $output;
            }

            $langType = Context::getLangType();
            $file = sprintf('%ssample/%s.html',$this->module_path,$langType);
            if(!file_exists(FileHandler::getRealPath($file))){
                $file = sprintf('%ssample/ko.html',$this->module_path);
            }
            $oMemberModel = &getModel('member');         
			if($identifierName == "user_id") {
            	$member_srl = $oMemberModel->getMemberSrlByUserID($user_id_list[0]);
            	}
            else {
            	$member_srl = $oMemberModel->getMemberSrlByEmailAddress($user_id_list[0]);
            }
            $doc->module_srl = $module_srl;
            $doc->title = Context::getLang('sample_title');
            $doc->tags = Context::getLang('sample_tags');
            $doc->content = $args->post_editor_skin === 'dreditor' && $oUpgletyleModel->hasMaterial()
                ? FileHandler::readFile($file)
                : '<p>'.htmlspecialchars(Context::getLang('upgletyle_welcome_content'), ENT_QUOTES, 'UTF-8').'</p>';
            $doc->member_srl = $member_info->member_srl;
            $doc->user_id = $member_info->user_id;
            $doc->user_name = $member_info->user_name;
            $doc->nick_name = $member_info->nick_name;
            $doc->email_address = $member_info->email_address;
            $doc->homepage = $member_info->homepage;
            $output = $oDocumentController->insertDocument($doc, true);
            if(!$output->toBool()) return $output;

            $output = new BaseObject();
            $output->add('module_srl',$module_srl);
            return $output;
        }

        function procUpgletyleAdminUpdate() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_invalid_request');
            $id = Context::get('module_srl');
            $blog = getModel('module')->getModuleInfoByModuleSrl($id);
            $source = Context::get('site_srl');
            if(!$blog || $blog->module !== 'upgletyle' || !VirtualSite::validNumber($source) || $source != $blog->site_srl)
                return new BaseObject(-1,'msg_invalid_request');
            $type = Context::get('access_type');
            $domain = $type === 'local' ? '' : VirtualSite::address(Context::get($type === 'vid' ? 'vid' : 'domain'),$type);
            $admins = array_values(array_filter(array_map('trim', explode(',',(string)Context::get('user_id'))),'strlen'));
            if(!$admins || !in_array($type,array('vid','domain','local'),true) || $domain === false) return new BaseObject(-1,'msg_invalid_request');
            $members = getModel('member');
            $identifier = $members->getMemberConfig()->identifier;
            foreach($admins as $admin) {
                $member = $identifier === 'email_address' ? $members->getMemberSrlByEmailAddress($admin) : $members->getMemberSrlByUserID($admin);
                if(!$member) return new BaseObject(-1,'msg_not_user');
            }
            $guard = VirtualSite::lockNames();
            if(!$guard->toBool()) return $guard;
            $db = DB::getInstance(); $db->begin();
            $r = executeQuery('module.lockSiteNames');
            if($r->toBool()) $r = $this->updateBlogSite($blog,$domain,$admins);
            if(!$r->toBool()) { $db->rollback(); VirtualSite::clearCache(); return $r; }
            $db->commit(); VirtualSite::clearCache();
            $this->setMessage('success_updated');
            return $r;
        }

        private function updateBlogSite($blog,$domain,$admins) {
            require_once _XE_PATH_.'modules/module/VirtualSiteManager.php';
            $mc = getController('module');
            $site_id = $blog->site_srl;
            if($site_id) {
                $site = VirtualSiteManager::detail($site_id);
                if(!$site || $site->owner !== 'upgletyle' || $site->index_module_srl != $blog->module_srl) return new BaseObject(-1,'msg_invalid_request');
                if($domain === '') {
                    if(count($site->modules) !== 1) return new BaseObject(-1,'msg_invalid_request');
                    $r = $mc->updateSite((object)array('site_srl'=>$site_id,'index_module_srl'=>0));
                    if($r->toBool()) $r = $mc->updateModuleSite($blog->module_srl,0);
                    if(!$r->toBool()) return $r;
                    $empty = VirtualSiteManager::detail($site_id);
                    $r = VirtualSiteManager::remove($site_id,'ordinary',$empty->revision);
                    if(!$r->toBool()) return $r;
                    $site_id = 0;
                } else {
                    $r = $mc->updateSite((object)array('site_srl'=>$site_id,'domain'=>$domain));
                    if(!$r->toBool()) return $r;
                }
            } elseif($domain !== '') {
                $r = $mc->insertSite($domain,0);
                if(!$r->toBool()) return $r;
                $site_id = $r->get('site_srl');
                $r = $mc->updateModuleSite($blog->module_srl,$site_id);
                if($r->toBool()) $r = $mc->updateSite((object)array('site_srl'=>$site_id,'index_module_srl'=>$blog->module_srl));
                if(!$r->toBool()) return $r;
            }
            if($site_id) {
                $r = $mc->insertSiteAdmin($site_id,$admins);
                if(!$r->toBool()) return $r;
            }
            $mc->deleteAdminId($blog->module_srl);
            foreach($admins as $admin) {
                $r = $mc->insertAdminId($blog->module_srl,$admin);
                if(!$r || !$r->toBool()) return new BaseObject(-1,'msg_not_user');
            }
            $member = getModel('member');
            $config = $member->getMemberConfig();
            $owner = $config->identifier === 'email_address' ? $member->getMemberSrlByEmailAddress($admins[0]) : $member->getMemberSrlByUserID($admins[0]);
            return executeQuery('upgletyle.updateUpgletyle',(object)array('module_srl'=>$blog->module_srl,'member_srl'=>$owner));
        }

        function procUpgletyleAdminSwitch() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_not_permitted');
            $args = new stdClass();
            $site_srl = Context::get('site_srl');
            $skin = Context::get('skin');

            if(!VirtualSite::validNumber($site_srl) || !$site_srl || !is_string($skin) || !preg_match('/^[A-Za-z0-9_-]+$/D',$skin)) return new BaseObject(-1,'msg_invalid_request');
            $oModuleModel = &getModel('module');
            $site_info = $oModuleModel->getSiteInfo($site_srl);
            $module_srl = $site_info->index_module_srl;
			$module_info = $oModuleModel->getModuleInfoByModuleSrl($module_srl);

			if($module_info->module == 'upgletyle') {
				
				//get upgletyle data
				$args->module_srl = $module_srl;
				$output = executeQuery('upgletyle.getUpgletyleOnly', $args);
				if(!$output->toBool()) return $output;
				else $upgletyle_data = $output->data;

				unset($args);
            $args = new stdClass();
				$args->textyle_title = $upgletyle_data->upgletyle_title;
				$args->textyle_content = $upgletyle_data->upgletyle_content;
				$args->profile_content = $upgletyle_data->profile_content;
				$args->post_prefix = $upgletyle_data->post_prefix;
				$args->post_suffix = $upgletyle_data->post_suffix;
				$args->subscription_date = $upgletyle_data->subscription_date;
				$args->module_srl = $upgletyle_data->module_srl;
				$args->member_srl = $upgletyle_data->member_srl;
				$args->post_style = $upgletyle_data->post_style;
				$args->post_list_count = $upgletyle_data->post_list_count;
				$args->comment_list_count = $upgletyle_data->comment_list_count;
				$args->guestbook_list_count = $upgletyle_data->guestbook_list_count;
				$args->input_email = $upgletyle_data->input_email;
				$args->input_website = $upgletyle_data->input_website;
				$args->post_editor_skin = $upgletyle_data->post_editor_skin;
				$args->post_use_prefix = $upgletyle_data->post_use_prefix;
				$args->post_use_suffix = $upgletyle_data->post_use_suffix;
				$args->comment_editor_skin = $upgletyle_data->comment_editor_skin;
				$args->comment_editor_colorset = $upgletyle_data->comment_editor_colorset;
				$args->guestbook_editor_skin = $upgletyle_data->guestbook_editor_skin;
				$args->guestbook_editor_colorset = $upgletyle_data->guestbook_editor_colorset;
				$args->timezone = $upgletyle_data->timezone;
				$output = executeQuery('textyle.insertTextyle', $args);
				if(!$output->toBool()) return $output;

				unset($args);
            $args = new stdClass();
				$args->module_srl = $module_srl;
				$output = executeQuery('upgletyle.deleteUpgletyle', $args);
				if(!$output->toBool()) return $output;

				unset($args);
            $args = new stdClass();
				$args->mid = 'textyle';
				$args->module = 'textyle';
			}
			elseif($module_info->module == 'textyle') {

				//get textyle data
				$args->module_srl = $module_srl;
				$output = executeQuery('upgletyle.getTextyleOnly', $args);
				if(!$output->toBool()) return $output;
				else $textyle_data = $output->data;

				unset($args);
            $args = new stdClass();
				$args->upgletyle_title = $textyle_data->textyle_title;
				$args->upgletyle_content = $textyle_data->textyle_content;
				$args->profile_content = $textyle_data->profile_content;
				$args->post_prefix = $textyle_data->post_prefix;
				$args->post_suffix = $textyle_data->post_suffix;
				$args->subscription_date = $textyle_data->subscription_date;
				$args->module_srl = $textyle_data->module_srl;
				$args->member_srl = $textyle_data->member_srl;
				$args->post_style = $textyle_data->post_style;
				$args->post_list_count = $textyle_data->post_list_count;
				$args->comment_list_count = $textyle_data->comment_list_count;
				$args->guestbook_list_count = $textyle_data->guestbook_list_count;
				$args->input_email = $textyle_data->input_email;
				$args->input_website = $textyle_data->input_website;
				$args->post_editor_skin = $textyle_data->post_editor_skin;
				$args->post_use_prefix = $textyle_data->post_use_prefix;
				$args->post_use_suffix = $textyle_data->post_use_suffix;
				$args->comment_editor_skin = $textyle_data->comment_editor_skin;
				$args->comment_editor_colorset = $textyle_data->comment_editor_colorset;
				$args->guestbook_editor_skin = $textyle_data->guestbook_editor_skin;
				$args->guestbook_editor_colorset = $textyle_data->guestbook_editor_colorset;
				$args->timezone = $textyle_data->timezone;
				$output = executeQuery('upgletyle.insertUpgletyle', $args);
				if(!$output->toBool()) return $output;

				unset($args);
            $args = new stdClass();
				$args->module_srl = $module_srl;
				$output = executeQuery('textyle.deleteTextyle', $args);
				if(!$output->toBool()) return $output;

				unset($args);
            $args = new stdClass();
				$args->mid = 'upgletyle';
				$args->module = 'upgletyle';
			}
	
			$args->site_srl = $site_srl;
            $args->module_srl = $module_srl;
			$args->skin = $skin;
            $oModuleController = &getController('module');
            $output = $oModuleController->updateModule($args);
            if(!$output->toBool()) return $output;

			//Skin reset
			if($module_info->module == 'upgletyle') {
				$oTextyleController = &getController('textyle');
				$oTextyleController->resetSkin($module_srl, $skin);
			}
			elseif($module_info->module == 'textyle') {
				$oUpgletyleController = &getController('upgletyle');
				$oUpgletyleController->resetSkin($module_srl, $skin);
			}

            $this->add('module','upgletyle');
            $this->add('page',Context::get('page'));
            $this->setMessage('success_switched');
		}

        function procUpgletyleAdminDelete() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_invalid_request');
            require_once _XE_PATH_.'modules/module/VirtualSiteManager.php';
            $blog = getModel('module')->getModuleInfoByModuleSrl(Context::get('module_srl'));
            if(!$blog || $blog->module !== 'upgletyle' || !VirtualSite::validNumber(Context::get('site_srl')) || $blog->site_srl != Context::get('site_srl')) return new BaseObject(-1,'msg_invalid_request');
            if($blog->site_srl) {
                $site = VirtualSiteManager::detail($blog->site_srl);
                if(!$site || $site->index_module_srl != $blog->module_srl) return new BaseObject(-1,'msg_invalid_request');
                $r = VirtualSiteManager::remove($blog->site_srl,'upgletyle',Context::get('revision'));
            } else {
                if(VirtualSite::lookup(0)->index_module_srl == $blog->module_srl) return new BaseObject(-1,'msg_invalid_request');
                $r = getController('module')->onlyDeleteModule($blog->module_srl);
            }
            if($r->toBool()) $this->setMessage('success_deleted');
            return $r;
        }

        function procUpgletyleAdminInsertCustomMenu() {
            $oModuleController = &getController('module');
            $oModuleModel = &getModel('module');

            $config = $oModuleModel->getModuleConfig('upgletyle');
            if(!$config) $config = new stdClass();
            $hidden_menu = array();
            $second_menus = Context::getLang('upgletyle_second_menus');

            $args = Context::getRequestVars();
            foreach($args as $key => $val) {
                if(strpos($key, 'hidden_')===false || $val!='Y') continue;
                $k = substr($key, 7);
                if(preg_match('/^([0-9]+)$/', $k)) {
                    $subs = $second_menus[$k];
                    if(!empty($subs)) {
                        $h = array_keys($subs);
                        for($i=0,$c=count($h);$i<$c;$i++) $hidden_menu[] = strtolower($h[$i]);
                    }
                }
                $hidden_menu[] = $k;
            }

            $config->hidden_menu = $hidden_menu;

            if(!$config->attached_menu || !is_array($config->attached_menu)) $config->attached_menu = array();

            $attached = array();
            foreach($args as $key => $val) {
                if(strpos($key, 'custom_act_')!==false && $val) {
                    $idx = substr($key, 11);
                    if(!isset($attached[$idx])) $attached[$idx] = new stdClass();
                    $attached[$idx]->act = $val;
                } elseif(strpos($key, 'custom_name_')!==false && $val) {
                    $idx = substr($key, 12);
                    if(!isset($attached[$idx])) $attached[$idx] = new stdClass();
                    $attached[$idx]->name = $val;

                }
            }

            if(count($attached)) {
                foreach($attached as $key => $val) {
                    if(!$val->act || !$val->name) continue;
                    $config->attached_menu[$key][$val->act] = $val->name;
                }
            }

            foreach($args as $key => $val) {
                if(strpos($key, 'delete_')===false || $val!='Y') continue;
                $delete_menu[] = substr($key, 7);
            }

            if(count($delete_menu)) {
                foreach($config->attached_menu as $key => $val) {
                    if(!count($val)) continue;
                    foreach($val as $k => $v) {
                        if(in_array(strtolower($k), $delete_menu)) unset($config->attached_menu[$key][$k]);
                    }
                }
            }
            $oModuleController->insertModuleConfig('upgletyle', $config);
        }

        function procUpgletyleAdminInsertBlogApiServices(){
            $args = Context::getRequestVars();

            if($args->textyle_blogapi_services_srl){
                $output = executeQuery('upgletyle.updateBlogApiService',$args);
            }else{
                $args->textyle_blogapi_services_srl = getNextSequence();
                $args->list_order = $args->textyle_blogapi_services_srl * -1;
                $output = executeQuery('upgletyle.insertBlogApiService',$args);
            }
        }

        function procUpgletyleAdminDeleteBlogApiServices(){
            $args = new stdClass();
            $args->textyle_blogapi_services_srl = Context::get('textyle_blogapi_services_srl');
            $output = executeQuery('upgletyle.deleteBlogApiService',$args);
            return $output;
        }

        function initUpgletyle($site_srl){
            $args = new stdClass();
            $obj = new stdClass();
            $doc = new stdClass();
            $oCounterController = &getController('counter');
            $oDocumentController = &getController('document');
            $oCommentController = &getController('comment');
            $oTagController = &getController('tag');
            $oAddonController = &getController('addon');
            $oTrackbackController = getController('trackback');
            $oUpgletyleModel = &getModel('upgletyle');
            $oMemberModel = &getModel('member');

            if(!VirtualSite::validNumber($site_srl) || !$site_srl) return new BaseObject(-1,'msg_invalid_request');
            require_once _XE_PATH_.'modules/module/VirtualSiteManager.php';
            $site_info = VirtualSiteManager::detail($site_srl);
            if(!$site_info || $site_info->owner !== 'upgletyle' || $site_info->state !== 'ready')
                return new BaseObject(-1,'msg_invalid_request');
            $module_srl = $site_info->index_module_srl;
            $oUpgletyle = new UpgletyleInfo($module_srl);
            $member_info = $oMemberModel->getMemberInfoByMemberSrl($oUpgletyle->getMemberSrl());
            if(!$member_info) return new BaseObject(-1,'msg_not_user');
            $oCounterController->deleteSiteCounterLogs($site_srl);
            $oAddonController->removeAddonConfig($site_srl);

            $args->module_srl = $module_srl;
            foreach(array('deleteUpgletyleReferer','deleteRefererHostsByModule','deleteUpgletyleApis','deleteUpgletyleGuestbook',
                'deleteUpgletyleSupporters','deletePublishLogs') as $query) {
                $output = executeQuery('upgletyle.'.$query,$args);
                if(!$output->toBool()) return $output;
            }

            FileHandler::removeFile(sprintf("./files/cache/upgletyle/textyle_deny/%d.php",$module_srl));
            FileHandler::removeDir($oUpgletyleModel->getUpgletylePath($module_srl));

            // delete document comment tag
            $output = $oDocumentController->triggerDeleteModuleDocuments($args);
            $output = $oCommentController->triggerDeleteModuleComments($args);
            $output = $oTagController->triggerDeleteModuleTags($args);
            if($oTrackbackController) $output = $oTrackbackController->triggerDeleteModuleTrackbacks($args);
            $args->module_srl = $args->module_srl *-1;

            $output = $oDocumentController->triggerDeleteModuleDocuments($args);
            $output = $oCommentController->triggerDeleteModuleComments($args);
            $output = $oTagController->triggerDeleteModuleTags($args);
            $args->module_srl = $args->module_srl *-1;

            // set category
            $obj->module_srl = $module_srl;
            $obj->title = Context::getLang('init_category_title');
            $oDocumentController->insertCategory($obj);

            FileHandler::copyDir($this->module_path.'skins/'.$this->skin, $oUpgletyleModel->getUpgletylePath($module_srl));

            $langType = Context::getLangType();
            $file = sprintf('%ssample/%s.html',$this->module_path,$langType);
            if(!file_exists(FileHandler::getRealPath($file))){
                $file = sprintf('%ssample/ko.html',$this->module_path);
            }

            $doc->module_srl = $module_srl;
            $doc->title = Context::getLang('sample_title');
            $doc->tags = Context::getLang('sample_tags');
            $doc->content = FileHandler::readFile($file);
            $doc->member_srl = $member_info->member_srl;
            $doc->user_id = $member_info->user_id;
            $doc->user_name = $member_info->user_name;
            $doc->nick_name = $member_info->nick_name;
            $doc->email_address = $member_info->email_address;
            $doc->homepage = $member_info->homepage;
            $output = $oDocumentController->insertDocument($doc, true);

            return $output->toBool() ? new BaseObject(0,'success_upgletyle_init') : $output;
        }

		function exportUpgletyle($site_srl,$export_type='ttxml'){
            $args = new stdClass();
            require_once($this->module_path.'libs/exportUpgletyle.php');
            $path = './files/cache/upgletyle/export/' . getNumberingPath($site_srl);
            FileHandler::makeDir($path);
            $dir = realpath($path);
            if (!$dir || !is_writable($dir)) return new BaseObject(-1, 'msg_upgletyle_file_save_failed');
            $temp = tempnam($dir, 'tt-');
            if ($temp === false) return new BaseObject(-1, 'msg_upgletyle_file_save_failed');
            $file = $path.basename($temp).'.xml';
            $site = getModel('module')->getSiteInfo($site_srl);
            $export = new TTXMLExport($temp);
            $export->setUpgletyle($site->index_module_srl);
            if (dirname($temp) !== $dir || !$export->exportFile() || !rename($temp, $file)) {
                unlink($temp);
                return new BaseObject(-1, 'msg_upgletyle_file_save_failed');
            }
            $args->site_srl = $site_srl;
            $args->export_file = $file;
            $output = executeQuery('upgletyle.updateExport', $args);
            if (!$output->toBool()) FileHandler::removeFile($file);
            return $output;
		}

		function procUpgletyleAdminExport(){
		    $args = new stdClass();
			$site_srl = Context::get('site_srl');
			if(!$site_srl) $site_srl = $this->module_info->site_srl;
			if(!$site_srl) return new BaseObject(-1,'msg_invalid_request');
			$export_type = Context::get('export_type');
			if(!$export_type) $export_type = 'ttxml';
			
			$args->site_srl = $site_srl;
			$output = executeQuery('upgletyle.getExport',$args);
			if(!$output->toBool()) return $output;
			if(!$output->data){
				if(!$args->export_type || $args->export_type!='xexml') $args->export_type='ttxml';
				$logged_info = Context::get('logged_info');
				$args->module_srl = $this->module_srl;
				$args->member_srl = $logged_info->member_srl;
				$output = executeQuery('upgletyle.insertExport',$args);
				if(!$output->toBool()) return $output;
			}

			return $this->exportUpgletyle($site_srl,$export_type);
		}

		function procUpgletyleAdminDeleteExportUpgletyle(){
			$site_srl = Context::get('site_srl');
			if(!$site_srl) return new BaseObject(-1,'msg_invalid_request');

			$this->deleteExport($site_srl);
		}

		function deleteExport($site_srl){
			$args = new stdClass();
			$args->site_srl = $site_srl;
			$output = executeQuery('upgletyle.getExport',$args);

			if($output->data){
				FileHandler::removeFile($output->data->export_file);
				$args->site_srl = $site_srl;
				$output = executeQuery('upgletyle.deleteExport',$args);
				if(!$output->toBool()) return false;
			}
		}

		function procUpgletyleAdminInsertExtraMenuConfig(){
			$module_srl = Context::get('module_srl');

            $oModuleController = &getController('module');
            $oUpgletyleModel = &getModel('upgletyle');

			$vars = Context::getRequestVars();
			$allow_service = array();
            foreach($vars as $key => $val) {
                if(strpos($key,'allow_service_')===false) continue;
                $allow_service[substr($key, strlen('allow_service_'))] = $val;
            }

			$config = $oUpgletyleModel->getModulePartConfig($module_srl);
			$config->allow_service = $allow_service;

			if($module_srl){
                $oModuleController->insertModulePartConfig('upgletyle', $module_srl, $config);

			}else{
                $oModuleController->insertModuleConfig('upgletyle', $config);
			}
		}
    }
?>
