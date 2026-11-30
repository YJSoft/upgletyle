<?php
    /**
     * @class  upgletyleController
     * @author UPGLE (admin@upgle.com)
     * @brief  upgletyle module Controller class
     **/

    class upgletyleController extends upgletyle {
        /**
         * @brief Initialization
         **/
        function init() {
            $oUpgletyleModel = &getModel('upgletyle');
            $oModuleModel = &getModel('module');

            $site_module_info = Context::get('site_module_info');
            $site_srl = $site_module_info->site_srl;
            if($site_srl) {
                $this->module_srl = $site_module_info->index_module_srl;
                $this->module_info = $oModuleModel->getModuleInfoByModuleSrl($this->module_srl);
                Context::set('module_info',$this->module_info);
                Context::set('mid',$this->module_info->mid);
                Context::set('current_module_info',$this->module_info);
            }

            if(!$site_srl && $this->module_srl) $this->module_info = $oModuleModel->getModuleInfoByModuleSrl($this->module_srl);
            $this->custom_menu = $oUpgletyleModel->getUpgletyleCustomMenu();
            $this->upgletyle = $oUpgletyleModel->getUpgletyle($this->module_srl);
            $this->site_srl = $this->upgletyle->site_srl;
            Context::set('upgletyle',$this->upgletyle);

            if(strpos((string)$this->act,'procUpgletyle') === 0) {
                if(!$this->module_srl || !$this->module_info || $this->module_info->module !== 'upgletyle' || $this->module_info->site_srl != $site_srl)
                    return $this->stop('msg_invalid_request');
                $definition = $oModuleModel->getModuleActionXml('upgletyle');
                if(isset($definition->permission->{$this->act}) && $definition->permission->{$this->act} === 'root'
                    && !VirtualSite::administrator(true)) return $this->stop('msg_is_not_administrator');
                if(strpos($this->act,'procUpgletyleToolExtraMenu') === 0 && !$this->site_srl) return $this->stop('msg_invalid_request');
                $public = array('procUpgletyleLogin','procUpgletyleInsertComment','procUpgletyleDeleteComment','procUpgletyleCommentVerificationPassword',
                    'procUpgletyleGuestbookWrite','procUpgletyleGuestbookVerificationPassword','procUpgletyleGuestbookItemDelete');
                if(!in_array($this->act,$public,true) && (!$this->grant->manager || !Security::checkManagementRequest()))
                    return $this->stop('msg_not_permitted');
                $requestedSite = Context::get('site_srl');
                if($requestedSite !== null && $requestedSite !== '' && (!VirtualSite::validNumber($requestedSite) || $requestedSite != $site_srl))
                    return $this->stop('msg_invalid_request');
                $target = Context::get('module_srl');
                if($target && $target != $this->module_srl) return $this->stop('msg_invalid_request');
                $documents = $this->act === 'procUpgletyleToolExtraMenuUpdate' ? array() : Context::get('document_srl');
                if($documents === null || $documents === '') $documents = array();
                if(is_string($documents)) $documents = explode(',',str_replace('|@|',',',$documents));
                foreach((array)$documents as $id) {
                    if(!VirtualSite::validNumber($id)) return $this->stop('msg_invalid_request');
                    $document = getModel('document')->getDocument($id);
                    if($document->isExists() && abs($document->get('module_srl')) != $this->module_srl)
                        return $this->stop('msg_invalid_request');
                }
                $comments = Context::get('comment_srl');
                if($comments) foreach($this->requestedIds($comments) as $id) {
                    $comment = VirtualSite::validNumber($id) ? getModel('comment')->getComment($id) : null;
                    if(!$comment || ($comment->isExists() && $comment->get('module_srl') != $this->module_srl)) return $this->stop('msg_invalid_request');
                }
                $guests = Context::get('upgletyle_guestbook_srl');
                if($guests) foreach($this->requestedIds($guests) as $id) {
                    if(!VirtualSite::validNumber($id) || !$this->guestbookEntry($id)) return $this->stop('msg_invalid_request');
                }
                $category = Context::get('category_srl');
                if($category) {
                    $row = VirtualSite::validNumber($category) ? getModel('document')->getCategory($category) : null;
                    if(!$row || $row->module_srl != $this->module_srl) return $this->stop('msg_invalid_request');
                }
                $trash = Context::get('trash_srl');
                if($trash) foreach($this->requestedIds($trash) as $id) {
                    $r = VirtualSite::validNumber($id) ? getModel('trash')->getTrash($id) : null;
                    if(!$r || !$r->toBool() || !$r->data || $r->data->getOriginModule() !== 'document') return $this->stop('msg_invalid_request');
                    $document = unserialize($r->data->getSerializedObject());
                    if(empty($document->module_srl) || abs($document->module_srl) != $this->module_srl) return $this->stop('msg_invalid_request');
                }
            }

            // deny
            if(!$this->grant->manager){
                $vars = Context::gets('user_name','user_id','homepage','email_address');

                $deny = $oUpgletyleModel->checkDenyIP($this->module_srl,$_SERVER['REMOTE_ADDR']);
                if($deny) $this->stop('msg_not_permitted');

                $deny = $oUpgletyleModel->checkDenyUserName($this->module_srl,$vars->user_id);
                if($deny) $this->stop('msg_not_permitted');

                $deny = $oUpgletyleModel->checkDenyUserName($this->module_srl,$vars->user_name);
                if($deny) $this->stop('msg_not_permitted');

                $deny = $oUpgletyleModel->checkDenyEmail($this->module_srl,$vars->email_address);
                if($deny) $this->stop('msg_not_permitted');

                $deny = $oUpgletyleModel->checkDenySite($this->module_srl,$vars->homepage);
                if($deny) $this->stop('msg_not_permitted');
            }
        }


        private function requestedIds($input) {
            return is_array($input) ? $input : explode(',',str_replace('|@|',',',(string)$input));
        }

        private function guestbookEntry($id) {
            if(!$id) return false;
            $r = executeQuery('upgletyle.getUpgletyleGuestbook',(object)array('upgletyle_guestbook_srl'=>$id));
            return $r->toBool() && $r->data && $r->data->module_srl == $this->module_srl ? $r->data : false;
        }

        private function canEditGuestbook($id) {
            $entry = $this->guestbookEntry($id);
            $user = Context::get('logged_info');
            return $entry && ($this->grant->manager || (!empty($user->member_srl) && $entry->member_srl == $user->member_srl)
                || !empty($_SESSION['own_textyle_guestbook'][$id]));
        }

		function widgetCall($plugin, $type, $called_method, &$obj) {

			// todo why don't we call a normal class object ?
			$oModule = getModule($plugin, $type);

			if(!$oModule || !method_exists($oModule, $called_method))
			{
				return new BaseObject();
			}
			$output = $oModule->{$called_method}($obj);
			if(is_object($output) && method_exists($output, 'toBool') && !$output->toBool())
			{
				return $output;
			}
			elseif($output && !is_object($output)) 
			{
				$object = new BaseObject();
				$object->add('compiled_widget',$output);
				return $object;
			}
			return new BaseObject();
		}


        function procUpgletyleConfigCommunicationInsert(){
            $comment_config = new stdClass();
        	$logged_info = Context::get('logged_info');
            $oModuleModel = &getModel('module');
            $oModuleController = &getController('module');

            if(in_array(strtolower('dispUpgletyleToolConfigCommunication'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');
			
            $args = Context::getRequestVars();
            $args->module_srl = $this->module_srl;
            $args->member_srl = $logged_info->member_srl;
            $output = $this->updateUpgletyle($args);
            if(!$output->toBool()) return $output;

            $oRssAdminController = &getAdminController('rss');
            $open_rss = Context::get('rss_type');
            $output = $oRssAdminController->setRssModuleConfig($this->module_srl, $open_rss, 'Y');
            if(!$output->toBool()) return $output;

            $this->updateUpgletyleCommentEditor($this->module_srl, $args->comment_editor_skin, $args->comment_editor_colorset);

            $config = $oModuleModel->getModulePartConfig('upgletyle', $this->module_srl);

            //set twitter api parammeters
            $config->twitter_consumer_key = $args->twitter_consumer_key;
            $config->twitter_consumer_secret = $args->twitter_consumer_secret;
            $config->twitter_oauth_token = $args->twitter_oauth_token;
            $config->twitter_oauth_token_secret = $args->twitter_oauth_token_secret;
            $config->enable_twitter = ($config->twitter_consumer_key && $config->twitter_consumer_secret && $config->twitter_oauth_token && $config->twitter_oauth_token_secret) ? 'Y' :'N';
            
            $config->comment_grant = (int)$args->comment_grant;
            $config->guestbook_grant = (int)$args->guestbook_grant;
            $oModuleController->insertModulePartConfig('textyle',$this->module_srl, $config);

			$comment_config->comment_count = $args->comment_list_count;
            $oModuleController->insertModulePartConfig('comment',$this->module_srl, $comment_config);


			$this->setMessage('success_updated');

			$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedUrl('', 'mid', Context::get('mid'), 'act', 'dispUpgletyleToolConfigCommunication','vid',Context::get('vid'));
			$this->setRedirectUrl($returnUrl);
        }

        function procUpgletyleLogin() {
            $oMemberController = &getController('member');

            if(!$user_id) $user_id = Context::get('user_id');
            $user_id = trim($user_id);

            if(!$password) $password = Context::get('password');
            $password = trim($password);

            if(!$keep_signed) $keep_signed = Context::get('keep_signed');

            $stat = 0;

            if(!$user_id) {
                $stat = -1;
                $msg = Context::getLang('null_user_id');
            }
            if(!$password) {
                $stat = -1;
                $msg = Context::getLang('null_password');
            }

            if(!$stat) {
                $output = $oMemberController->doLogin($user_id, $password, $keep_signed=='Y'?true:false);
                if(!$output->toBool()) {
                    $stat = -1;
                    $msg = $output->getMessage();
                }
            }

            $this->add('stat',$stat);
            $this->setMessage($msg);
        }

        
    	function procUpgletyleCheckTwitter() {
            require_once($this->module_path.'libs/twitteroauth.php');
            $vars = Context::gets('twitter_consumer_key','twitter_consumer_secret','twitter_oauth_token','twitter_oauth_token_secret');
			$twitteroauth = new TwitterOAuth($vars->twitter_consumer_key, $vars->twitter_consumer_secret , $vars->twitter_oauth_token , $vars->twitter_oauth_token_secret);
			$credentials = $twitteroauth->get("account/verify_credentials");
            $error = $credentials->error;
            
            if($error == '') return new BaseObject(-1,'msg_success_to_twitter');
            return new BaseObject(-1,'msg_fail_to_twitter');
        }

        function updateUpgletyleCommentEditor($module_srl, $comment_editor_skin, $comment_editor_colorset) {
            $oEditorModel = &getModel('editor');
            $oModuleController = &getController('module');

            $editor_config = $oEditorModel->getEditorConfig($module_srl);

            $editor_config->editor_skin = getModel('upgletyle')->getUpgletyle($module_srl)->getPostEditorSkin();
            $editor_config->content_style = 'default';
            $editor_config->content_font = null;
            $editor_config->comment_editor_skin = $comment_editor_skin;
            $editor_config->sel_editor_colorset = null;
            $editor_config->sel_comment_editor_colorset = $comment_editor_colorset;
            $editor_config->enable_html_grant = array(1);
            $editor_config->enable_comment_html_grant = array(1);
            $editor_config->upload_file_grant = array(1);
            $editor_config->comment_upload_file_grant = array(1);
            $editor_config->enable_default_component_grant = array(1);
            $editor_config->enable_comment_default_component_grant = array(1);
            $editor_config->enable_component_grant = array(1);
            $editor_config->enable_comment_component_grant = array(1);
            $editor_config->editor_height = 500;
            $editor_config->comment_editor_height = 100;
            $editor_config->enable_autosave = 'N';
            $oModuleController->insertModulePartConfig('editor',$module_srl,$editor_config);
        }

        function updateUpgletyle($args){
            $output = executeQuery('upgletyle.updateUpgletyle', $args);
            return $output;
        }

        function procUpgletyleProfileUpdate(){
            $args = new stdClass();
            $tex = new stdClass();
            $oMemberController = &getController('member');

            if(in_array(strtolower('dispUpgletyleToolConfigProfile'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');

            // nickname, email
            $args->member_srl = $this->upgletyle->member_srl;
            $args->nick_name = Context::get('nick_name');
            $args->email_address = Context::get('email_address');
            $output = $oMemberController->updateMember($args);
            if(!$output->toBool()) return $output;

            $tex->profile_content = Context::get('profile_content');
            $tex->module_srl = $this->module_srl;
			$output = executeQuery('upgletyle.updateProfileContent',$tex);
            if(!$output->toBool()) return $output;

            if(Context::get('delete_photo')=='Y') {
                $this->deleteUpgletylePhoto($this->module_srl);
            }

			//profile image upload
            $photo = Context::get('photo');
            if($this->upgletyle && Context::isUploaded() && is_uploaded_file($photo['tmp_name'])) {
                $oMemberController->insertProfileImage($this->upgletyle->member_srl, $photo['tmp_name']);
            }


			$this->setMessage('success_updated');
			$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedUrl('', 'mid', 'upgletyle', 'act', 'dispUpgletyleToolConfigProfile','vid',Context::get('vid'));
			$this->setRedirectUrl($returnUrl);
        }

        function deleteUpgletylePhoto($module_srl){
            $oMemberController = &getController('member');
            Context::set('member_srl', $this->upgletyle->member_srl);
            $output = $oMemberController->procMemberDeleteProfileImage();
        }

        function updateUpgletyleInfo($module_srl,$args){
            $args->module_srl = $module_srl;
            $output = executeQuery('upgletyle.updateUpgletyle', $args);
            return $output;
        }

        function procUpgletyleInfoUpdate(){
            $oModuleController = &getController('module');
            $oModuleModel = &getModel('module');

            if(in_array(strtolower('dispUpgletyleToolConfigInfo'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');

            $args = Context::gets('upgletyle_title','upgletyle_content','permalink','permalink_userdefined','timezone');
            if ($args->permalink === 'permalink_userdefined') {
                $prefix = isset($args->permalink_userdefined) && $args->permalink_userdefined !== '' ? $args->permalink_userdefined : 'archive';
                if (!is_string($prefix) || !preg_match('/^[a-zA-Z0-9_]{1,40}$/D', $prefix)) return new BaseObject(-1, 'msg_invalid_request');
                $args->permalink = $prefix;
            } else {
                $args->permalink = 'permalink_default';
            }

			$args->module_srl = $this->module_srl;
            $output = executeQuery('upgletyle.updateUpgletyleInfo',$args);
            if(!$output->toBool()) return $output;

            $module_info = $oModuleModel->getModuleInfoByModuleSrl($this->module_srl);
            $module_info->browser_title = $args->upgletyle_title;
            $output = $oModuleController->updateModule($module_info);
            if(!$output->toBool()) return $output;

            if ($this->site_srl && Context::get('language')) {
                $site = new stdClass();
                $site->site_srl = $this->site_srl;
                $site->default_language = Context::get('language');
                $output = $oModuleController->updateSite($site);
                if (!$output->toBool()) return $output;
            }

            $favicon = Context::get('favicon');
            if (isset($favicon['error']) && $favicon['error'] != UPLOAD_ERR_NO_FILE) {
                if ($favicon['error'] != UPLOAD_ERR_OK || !$this->insertUpgletyleFavicon($this->module_srl, $favicon['tmp_name'])) return new BaseObject(-1, 'msg_upgletyle_file_save_failed');
            } elseif (Context::get('delete_icon') == 'Y' && !$this->deleteUpgletyleFavicon($this->module_srl)) {
                return new BaseObject(-1, 'msg_upgletyle_file_save_failed');
            }

			$this->setMessage('success_updated');
			$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedSiteUrl($this->upgletyle->domain, '', 'mid', $this->upgletyle->getMid(), 'act', 'dispUpgletyleToolConfigInfo');
			$this->setRedirectUrl($returnUrl);
        }

        function insertUpgletyleFavicon($module_srl, $source) {
            $oUpgletyleModel = &getModel('upgletyle');
            $path = $oUpgletyleModel->getUpgletyleFaviconPath($module_srl);
            if(!is_dir($path)) FileHandler::makeDir($path);
            $filename = sprintf('%sfavicon.ico', $path);
            return move_uploaded_file($source, $filename);
        }

        function deleteUpgletyleFavicon($module_srl){
            $oUpgletyleModel = &getModel('upgletyle');
            $path = $oUpgletyleModel->getUpgletyleFaviconPath($module_srl);
            $filename = sprintf('%s/favicon.ico', $path);
            return !file_exists($filename) || FileHandler::removeFile($filename);
        }

        /**
         * @brief comment insert
         **/
        function procUpgletyleInsertComment() {
            $oDocumentModel = &getModel('document');
            $oCommentModel = &getModel('comment');
            $oCommentController = &getController('comment');

			$oUpgletyleInfo = new UpgletyleInfo($this->upgletyle->upgletyle_srl);
			if(!$oUpgletyleInfo->isEnableComment())
			{
				return new BaseObject(-1, 'msg_not_permitted');
			}

            if(!$this->grant->write_comment) return new BaseObject(-1, 'msg_not_permitted');

            $obj = Context::gets('document_srl','comment_srl','parent_srl','content','password','nick_name','member_srl','email_address','homepage','is_secret','notify_message');
            $obj->module_srl = $this->module_srl;

            $oDocument = $oDocumentModel->getDocument($obj->document_srl);
            if(!$oDocument->isExists()) return new BaseObject(-1,'msg_not_permitted');

            if(!$obj->comment_srl) $obj->comment_srl = getNextSequence();
            else $comment = $oCommentModel->getComment($obj->comment_srl, $this->grant->manager);

            if($comment->comment_srl != $obj->comment_srl) {
                if($obj->parent_srl) {
                    $parent_comment = $oCommentModel->getComment($obj->parent_srl);
                    if(!$parent_comment->comment_srl) return new BaseObject(-1, 'msg_invalid_request');

                    $output = $oCommentController->insertComment($obj);

                } else {
                    $output = $oCommentController->insertComment($obj);
                }

                if($output->toBool() && $this->module_info->admin_mail) {
                    $oMail = new Mail();
                    $oMail->setTitle($oDocument->getTitleText());
                    $oMail->setContent( sprintf("From : <a href=\"%s#comment_%d\">%s#comment_%d</a><br/>\r\n%s", $oDocument->getPermanentUrl(), $obj->comment_srl, $oDocument->getPermanentUrl(), $obj->comment_srl, $obj->content));
                    $oMail->setSender($obj->nick_name, $obj->email_address);

                    $target_mail = explode(',',$this->module_info->admin_mail);
                    for($i=0;$i<count($target_mail);$i++) {
                        $email_address = trim($target_mail[$i]);
                        if(!$email_address) continue;
                        $oMail->setReceiptor($email_address, $email_address);
                        $oMail->send();
                    }
                }

            } else {
                $obj->parent_srl = $comment->parent_srl;
                $output = $oCommentController->updateComment($obj, $this->grant->manager);
                $comment_srl = $obj->comment_srl;
            }
            if(!$output->toBool()) return $output;

            $this->setMessage('success_registed');
            $this->add('mid', Context::get('mid'));
            $this->add('document_srl', $obj->document_srl);
            $this->add('comment_srl', $obj->comment_srl);
        }

        function procUpgletyleCommentVerificationPassword(){
            $output = $this->checkCommentVerificationPassword();
            if($output) return $output;
        }

        /**
         * @brief chech comment verification password
         **/
        function checkCommentVerificationPassword() {
            $password = Context::get('password');
            $document_srl = Context::get('document_srl');
            $comment_srl = Context::get('comment_srl');

            $oMemberModel = &getModel('member');

            if($comment_srl) {
                $oCommentModel = &getModel('comment');
                $oComment = $oCommentModel->getComment($comment_srl);
                if(!$oComment->isExists()) return new BaseObject(-1, 'msg_invalid_request');

                if(!$oMemberModel->isValidPassword($oComment->get('password'),$password)) return new BaseObject(-1, 'msg_invalid_password');

                $oComment->setGrant();
            }
        }


        function procUpgletyleGuestbookVerificationPassword() {
            $id = Context::get('upgletyle_guestbook_srl');
            $password = Context::get('password');
            $entry = $this->guestbookEntry($id);
            if(!$entry || $entry->member_srl || !is_string($password) || $password === '') return new BaseObject(-1,'msg_invalid_request');
            if(!getModel('member')->isValidPassword($entry->password,$password)) return new BaseObject(-1,'msg_invalid_password');
            $this->addGuestbookGrant($id);
        }

        function addGuestbookGrant($upgletyle_guestbook_srl){
            $_SESSION['own_textyle_guestbook'][$upgletyle_guestbook_srl]=true;
        }


        /**
         * @brief Guestbook insert
         **/
        function procUpgletyleGuestbookWrite(){
            $obj = new stdClass();
            $val = Context::gets('mid','nick_name','homepage','email_address','password','content','parent_srl','upgletyle_guestbook_srl','page','is_secret');

            // set
            $obj->module_srl = $this->module_srl;
            if(!$this->grant->write_comment || !$this->upgletyle->isEnableGuestbook() || ($val->upgletyle_guestbook_srl && !$this->canEditGuestbook($val->upgletyle_guestbook_srl))
                || ($val->parent_srl && !$this->guestbookEntry($val->parent_srl))) return new BaseObject(-1,'msg_not_permitted');
            $obj->content = removeHackTag($val->content);
            $obj->is_secret = $val->is_secret == 'Y' ?1:-1;

            // update
            if($val->upgletyle_guestbook_srl>0)
			{
				if($val->nick_name) $obj->user_name = $obj->nick_name = $val->nick_name;
				if($val->email_address) $obj->email_address = $val->email_address;
                if($val->homepage) $obj->homepage = $val->homepage;
                if($val->password) $obj->password = getModel('member')->hashPassword($val->password,'bcrypt');

                $obj->upgletyle_guestbook_srl = $val->upgletyle_guestbook_srl;
                $output = executeQuery('upgletyle.updateUpgletyleGuestbook', $obj);
			}

            // insert
            else
			{
                // if logined
                if(Context::get('is_logged')) {
                    $logged_info = Context::get('logged_info');
                    $obj->member_srl = $logged_info->member_srl;
                    $obj->user_id = $logged_info->user_id;
                    $obj->user_name = $logged_info->user_name;
                    $obj->nick_name = $logged_info->nick_name;
                    $obj->email_address = $logged_info->email_address;
                    $obj->homepage = $logged_info->homepage;
                }else{
                    $obj->user_name = $obj->nick_name = $val->nick_name;
                    $obj->email_address = $val->email_address;
                    $obj->homepage = $val->homepage;
                    if(!is_string($val->password) || $val->password === '') return new BaseObject(-1,'msg_invalid_request');
                    $obj->password = getModel('member')->hashPassword($val->password,'bcrypt');
                }

                $obj->upgletyle_guestbook_srl = getNextSequence();
                // reply
                if($val->parent_srl>0){
                    $obj->parent_srl = $val->parent_srl;
                    $obj->list_order = $obj->parent_srl * -1;
                }else{
                    $obj->list_order = $obj->upgletyle_guestbook_srl * -1;
                }
                $output = executeQuery('upgletyle.insertUpgletyleGuestbook', $obj);
            }
            if(!$output->toBool()) return $output;

            $this->addGuestbookGrant($obj->upgletyle_guestbook_srl);
            $obj->guestbook_count = 1;
            $output = $this->updateUpgletyleSupporter($obj);
            $this->add('page',$val->page?$val->page:1);
        }

        function procUpgletyleNotifyItemDelete(){
            $notified_srl = Context::get('notified_srl');
            $child_notified_srl = Context::get('child_notified_srl');
            if(!$notified_srl && !$child_notified_srl) return new BaseObject(-1,'msg_invalid_request');
            $oNotifyAdminController = getAdminController('tccommentnotify');
            if(!$oNotifyAdminController || !VirtualSite::administrator(true)) return new BaseObject(-1,'msg_not_permitted');
            if($notified_srl)
            {
                $parent_list = explode(',', $notified_srl);
                foreach($parent_list as $parent_srl)
                {
                    $oNotifyAdminController->deleteParent($parent_srl);
                }
            }
            if($child_notified_srl)
            {
                $children_list = explode(',', $child_notified_srl);
                foreach($children_list as $child_srl)
                {
                    $oNotifyAdminController->deleteChild($child_srl);
                }
            }
        }


        /**
         * @brief Guestbook item delete
         **/
        function procUpgletyleGuestbookItemDelete(){
            $upgletyle_guestbook_srl = Context::get('upgletyle_guestbook_srl');
            if(!$upgletyle_guestbook_srl) return new BaseObject(-1,'msg_invalid_request');

            $logged_info = Context::get('logged_info');
            if(!$this->canEditGuestbook($upgletyle_guestbook_srl)) return new BaseObject(-1,'msg_not_permitted');
            $output = $this->deleteGuestbookItem($upgletyle_guestbook_srl);
            return $output;
        }

        /**
         * @brief Guestbook items delete
         **/
        function procUpgletyleGuestbookItemsDelete(){
            $oUpgletyleModel = &getModel('upgletyle');

            $upgletyle_guestbook_srl = Context::get('upgletyle_guestbook_srl');
            if(!$upgletyle_guestbook_srl) return new BaseObject(-1,'msg_invalid_request');

            $upgletyle_guestbook_srl = explode(',',trim($upgletyle_guestbook_srl));
            rsort($upgletyle_guestbook_srl);
            if(count($upgletyle_guestbook_srl)<1) return new BaseObject(-1,'msg_invalid_request');

            foreach($upgletyle_guestbook_srl as $k => $srl){
                $output = $this->deleteGuestbookItem($srl);
                if(!$output->toBool()) return $output;
            }
        }

        function deleteGuestbookItem($upgletyle_guestbook_srl){
            $pobj = new stdClass();
            $obj = new stdClass();
            $oUpgletyleModel = &getModel('upgletyle');
            $output = $oUpgletyleModel->getUpgletyleGuestbook($upgletyle_guestbook_srl);
            $oGuest = $output->data;

            if(!$oGuest) return new BaseObject(-1,'msg_invalid_request');

            // delete children
            $pobj->parent_srl = $upgletyle_guestbook_srl;
            $output = executeQueryArray('upgletyle.getUpgletyleGuestbook', $pobj);
            if($output->data){
                foreach($output->data as $k=>$v){
                    $poutput = $this->deleteGuestbookItem($v->upgletyle_guestbook_srl);
                    if(!$poutput->toBool()) return $poutput;
                }
            }


            $obj->upgletyle_guestbook_srl = $upgletyle_guestbook_srl;
            $output = executeQuery('upgletyle.deleteUpgletyleGuestbookItem', $obj);
            if(!$output->toBool()) return $output;

            if($oGuest->upgletyle_guestbook_srl) {
                $obj->module_srl = $oGuest->module_srl;
                $obj->member_srl = $oGuest->member_srl;
                $obj->nick_name = $oGuest->nick_name;
                $obj->homepage = $oGuest->homepage;
                $obj->guestbook_count = -1;
                $output = $this->updateUpgletyleSupporter($obj);
            }
            return $output;
        }


        /**
         * @brief Guestbook secret on/off
         **/
        function procUpgletyleGuestbookItemsChangeSecret(){
            $args = new stdClass();
            $s_args = Context::getRequestVars();
            $upgletyle_guestbook_srl = $s_args->upgletyle_guestbook_srl;

            if(preg_match('/^([0-9,]+)$/',$upgletyle_guestbook_srl)) $upgletyle_guestbook_srl = explode(',',$upgletyle_guestbook_srl);
            else $upgletyle_guestbook_srl = array($upgletyle_guestbook_srl);
            if(count($upgletyle_guestbook_srl)<1) return new BaseObject(-1,'error');

            $args->upgletyle_guestbook_srl = join(',',$upgletyle_guestbook_srl);
            $output = executeQuery('upgletyle.updateUpgletyleGuestbookItemsChangeSecret', $args);
            if(!$output->toBool()) return $output;
        }

        /**
         * @brief Comment item delete
         **/
        function procUpgletyleCommentItemDelete(){
            $comment_srl = Context::get('comment_srl');

            if($comment_srl<1) return new BaseObject(-1,'error');
            $comment_srl = explode(',',trim($comment_srl));
            if(count($comment_srl)<1) return new BaseObject(-1,'msg_invalid_request');

            $oCommentController = &getController('comment');

            for($i=0,$c=count($comment_srl);$i<$c;$i++){
                $output = $oCommentController->deleteComment($comment_srl[$i], $this->grant->manager);
                if(!$output->toBool()) return $output;
            }

            $this->add('mid', Context::get('mid'));
            $this->add('page', Context::get('page'));
            $this->add('document_srl', $output->get('document_srl'));
            $this->setMessage('success_deleted');
        }

        function procUpgletyleCommentItemSetSecret(){
            $args = new stdClass();
            $is_secret = Context::get('is_secret');
            $args->is_secret = $is_secret =='Y' ? 'Y' : 'N';

            $args->comment_srl = Context::get('comment_srl');
            $args->module_srl = Context::get('module_srl');
            $oCommentController = &getController('comment');
            $output = $oCommentController->updateComment($args, $this->grant->manager);
            $this->add('mid', Context::get('mid'));
            $this->add('page', Context::get('page'));
            $this->add('document_srl', $output->get('document_srl'));
        }

        /**
         * @brief Trackback item delete
         **/
        function procUpgletyleTrackbackItemDelete(){
            $trackback_srl = Context::get('trackback_srl');

            if($trackback_srl<1) return new BaseObject(-1,'error');
            $trackback_srl = explode(',',trim($trackback_srl));
            if(count($trackback_srl)<1) return new BaseObject(-1,'msg_invalid_request');

            // the trackback module was removed from Rhymix (and XE before it) due to spam abuse
            $oTrackbackController = &getController('trackback');
            if(!$oTrackbackController) return new BaseObject(-1,'msg_invalid_request');

            for($i=0,$c=count($trackback_srl);$i<$c;$i++){
                $output = $oTrackbackController->deleteTrackback($trackback_srl[$i], $this->grant->manager);
                if(!$output->toBool()) return $output;
            }

            $this->add('mid', Context::get('mid'));
            $this->add('page', Context::get('page'));
            $this->add('document_srl', $output->get('document_srl'));
            $this->setMessage('success_deleted');
        }

        /**
         * @brief deny insert
         **/
        function procUpgletyleDenyInsert(){
            $args = new stdClass();
            if(in_array(strtolower('dispUpgletyleToolCommunicationSpam'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');

            $var = Context::getRequestVars();
            if(!$var->deny_type || !$var->deny_content) return new BaseObject(-1,'msg_invalid_request');

            $args->module_srl = $this->module_srl;
            $args->deny_type = $var->deny_type;
            $args->deny_content = $var->deny_content;
            return $this->insertDeny($args);
        }

        /**
         * @brief deny insert
         **/
        function procUpgletyleDenyInsertList(){
            $args = new stdClass();
            $var = Context::getRequestVars();
            $deny = array();
            $deny['S'] = explode('|',$var->homepage);
            $deny['M'] = explode('|',$var->email_address);
            $deny['I'] = explode('|',$var->ipaddress);
            $deny['N'] = explode('|',$var->user_name);

            $i=0;
            foreach($deny as $type => $contents){
                foreach($contents as $k => $content){
                    if(!trim($content)) continue;
                    unset($args);
            $args = new stdClass();
                    $args->textyle_deny_srl = getNextSequence();
                    $args->module_srl = $this->module_srl;
                    $args->deny_type = $type;
                    $args->deny_content = trim($content);

                    $output = $this->insertDeny($args);
                    if(!$output->toBool()) return $output;
                    $i++;
                }
            }

            return $output;
        }

        function insertDeny($obj){
            $args = new stdClass();
            $oUpgletyleModel = &getModel('upgletyle');
            $check = $oUpgletyleModel->_checkDeny($obj->module_srl,$obj->deny_type,$obj->deny_content);
            if($check) return new BaseObject();

            $this->deleteUpgletyleDenyFile($obj->module_srl);
            $args->textyle_deny_srl = getNextSequence();
            $args->module_srl = $obj->module_srl;
            $args->deny_type = $obj->deny_type;
            $args->deny_content = $obj->deny_content;
            $output = executeQuery('upgletyle.insertUpgletyleDeny', $args);

            return $output;
        }

        /**
         * @brief deny delete
         **/
        function procUpgletyleDenyDelete(){
            $args = new stdClass();
            $s_args = Context::getRequestVars();
            if(!$s_args->textyle_deny_srl) return new BaseObject(-1,'msg_invalid_request');
            $this->deleteUpgletyleDenyFile($this->module_srl);
            $args->textyle_deny_srl = $s_args->textyle_deny_srl;
            $output = executeQuery('upgletyle.deleteUpgletyleDeny', $args);
            if(!$output->toBool()) return $output;
        }

        function deleteUpgletyleDenyFile($module_srl){
            $oUpgletyleModel = &getModel('upgletyle');
            $cache_file = $oUpgletyleModel->getDenyCacheFile($module_srl);
            FileHandler::removeFile($cache_file);
        }
		
		//글쓰기 화면에서 저장, 미리보기, 발행 눌렀을때
        function procUpgletylePostsave(){
            $args = new stdClass();
            $publish_option = new stdClass();

            $oDocumentModel = &getModel('document');
            $oDocumentController = &getController('document');
            $oUpgletyleModel = &getModel('upgletyle');
            
            $var = Context::getRequestVars();
            $site_module_info = Context::get('site_module_info');

            $oDocument = $oDocumentModel->getDocument($var->document_srl);
            $var->is_secret = ($oDocument->isSecret()) ? 'Y' : 'N';

            if($oDocument->isExists()) {
				$vars = $var;
				$vars->module_srl = $this->module_srl;
                $output = $this->updatePost($vars);
                if(!$output->toBool()) return $output;
                $document_srl = $oDocument->document_srl;
                $alias = $oDocumentModel->getAlias($output->get('document_srl'));
	            if($var->alias != $alias){
	                $output = $oDocumentController->insertAlias($this->module_srl,$output->get('document_srl'),$var->alias);
	                if(!$output->toBool()) return $output;
	            }
				//module_srl 마이너스로 재가공(document모듈에서 충돌)
				if($oDocument->get('module_srl') < 0) {
					$this->updateModuleSrlMinus($document_srl,$this->module_srl);
					if(!$output->toBool()) return $output;
				}
            } else {
                $output = $this->savePost($var);
                if(!$output->toBool()) return $output;
                if(preg_match('/<IMG/', $var->content) || preg_match('/<img/', $var->content)) unset($GLOBALS['XE_DOCUMENT_LIST'][$output->get('document_srl')]);
				$oDocument = $oDocumentModel->getDocument($output->get('document_srl'));

				$this->updateModuleSrlMinus($output->get('document_srl'),$this->module_srl);
	            if(!$output->toBool()) return $output;

				$document_srl = $output->get('document_srl');
	            if(!$output->toBool()) return $output;
	            $alias = $oDocumentModel->getAlias($output->get('document_srl'));
	            if($var->alias != $alias){
	                $output = $oDocumentController->insertAlias($this->module_srl,$output->get('document_srl'),$var->alias);
	                if(!$output->toBool()) return $output;
	            }
            }

            $this->add('mid', Context::get('mid'));
            $this->add('document_srl', $document_srl);
			$this->add('preview', $var->preview);
			$this->add('type', 'save');

			//Call a trigger
			if(!$var->document_srl) $var->document_srl = $document_srl;
			$triggerOutput = ModuleHandler::triggerCall('upgletyle.procUpgletylePostsave', 'before', $var);
			if(!$triggerOutput->toBool())
			{
				return $triggerOutput;
			}

            if($var->publish == 'Y') 
            {
                $args->document_srl = $document_srl;
                $output = executeQuery('upgletyle.getPublishLogs', $args);
                $isPublished = (!$output->data) ? false : true;


                if(!$isPublished){
                    $args->update_order = $args->list_order = getNextSequence()*-1;
                    $args->document_srl = $document_srl;
                    $args->module_srl = $this->module_srl;
                    $output = executeQuery('document.updateDocumentOrder',$args);
                }
                $oPublish = $oUpgletyleModel->getPublishObject($this->module_srl, $document_srl);
                $oPublish->trackbacks = array();
                $publish_option->trackbacks = array();
                $publish_option->blogapis = array();

                foreach($var as $key => $val) {
                    if(preg_match('/^trackback_(url|charset)([0-9]*)$/i', $key, $match)&&$val) $publish_option->trackbacks[(int)$match[2]][$match[1]] = $val;
                    else if(preg_match('/^blogapi_([0-9]+)$/i', $key, $match) && $val=='Y') $publish_option->blogapis[$match[1]]->send_api = true;
                    else if(preg_match('/^blogapi_category_([0-9]+)$/i', $key, $match)) $publish_option->blogapis[$match[1]]->category = $val;
                    else if($key == 'send_twitter' && $val == 'Y') $publish_option->send_twitter = true;
                }


                if(count($publish_option->trackbacks)) foreach($publish_option->trackbacks as $key => $val) $oPublish->addTrackback($val['url'], $val['charset']);
                if(count($publish_option->blogapis)) foreach($publish_option->blogapis as $key => $val) if($val->send_api) $oPublish->addBlogApi($key, $val->category);
                
                $oPublish->setTwitter($publish_option->send_twitter);
                $oPublish->save();


                $var->publish_date_yyyymmdd = preg_replace("/[^0-9]/",'',$var->publish_date_yyyymmdd);
                if($var->subscription=='Y' && $var->publish_date_yyyymmdd) {

                    $var->publish_date_hh = preg_replace("/[^0-9]/",'',$var->publish_date_hh);
                    $var->publish_date_ii = preg_replace("/[^0-9]/",'',$var->publish_date_ii);
                    $var->publish_date_hh = $var->publish_date_hh ? $var->publish_date_hh : 0;
                    $var->publish_date_ii = $var->publish_date_ii ? $var->publish_date_ii : 0;
                    $var->publish_date = sprintf("%s%02d%02d00",$var->publish_date_yyyymmdd, $var->publish_date_hh , $var->publish_date_ii);

                    if($var->publish_date > date('YmdHis')){
                        $args->document_srl = $document_srl;
                        $args->module_srl = $this->module_srl;
                        $args->publish_date = $var->publish_date;

                        $output = executeQuery('upgletyle.deleteUpgletyleSubscriptionByDocumentSrl', $args);
                        $output = executeQuery('upgletyle.insertUpgletyleSubscription', $args);
                        if(!$output->toBool()) return $output;

                        // update module_srl for subscription
                        $args->module_srl = abs($this->module_srl) * -1;
                        $args->category_srl = $var->category_srl;
						$args->content = $var->content;
                        $output = executeQuery('document.updateDocumentModule', $args);
                        if(!$output->toBool()) return $output;

                        $this->syncUpgletyleSubscriptionDate($this->module_srl);
                        $subscripted = true;
                    }
                }
                $oDocumentController->updateCategoryCount($this->module_srl,$var->category_srl);
                if(!$subscripted) {
                    executeQuery('upgletyle.deleteUpgletyleSubscriptionByDocumentSrl', $args);
                    $oPublish->publish();
                }


				$this->add('type', 'publish');
	            $this->setMessage('success_saved_published');

            }  
            else {
	            $this->setMessage('success_saved');
             }
        }

        function procUpgletylePostPublish() {
            $args = new stdClass();
            $publish_option = new stdClass();
            $oUpgletyleModel = &getModel('upgletyle');
            $oDocumentModel = &getModel('document');
            $oDocumentController = &getController('document');
            $subscripted = false;

            $var = Context::getRequestVars();
            $oDocument = $oDocumentModel->getDocument($var->document_srl);
            $vars = $oDocument->getObjectVars();
            $vars->tags = $var->tags;
            $vars->module_srl = $this->module_srl;
            $vars->category_srl = $var->category_srl;
            $vars->allow_comment = $var->allow_comment;
            $vars->allow_trackback = $var->allow_trackback;

            $output = $this->updatePost($vars);
            if(!$output->toBool()) return $output;

            $args->document_srl = $var->document_srl;
            $output = executeQuery('upgletyle.getPublishLogs', $args);
            $isPublished = (!$output->data) ? false : true;

            if($isPublished){
                $args->update_order = $args->list_order = getNextSequence()*-1;
                $args->document_srl = $var->document_srl;
                $args->module_srl = $this->module_srl;
                $output = executeQuery('document.updateDocumentOrder',$args);
            }

            $var->alias = trim($var->alias);
            if($var->use_alias=='Y' && $var->alias){
                $output = $oDocumentController->insertAlias($this->module_srl,$var->document_srl,$var->alias);
                if(!$output->toBool()) return $output;
            }

            $this->add('mid', Context::get('mid'));
            $this->add('document_srl', $output->get('document_srl'));

            $oPublish = $oUpgletyleModel->getPublishObject($this->module_srl, $var->document_srl);
            $oPublish->trackbacks = array();
            $publish_option->trackbacks = array();
            $publish_option->blogapis = array();

            foreach($var as $key => $val) {
                if(preg_match('/^trackback_(url|charset)([0-9]*)$/i', $key, $match)&&$val) $publish_option->trackbacks[(int)$match[2]][$match[1]] = $val;
                else if(preg_match('/^blogapi_([0-9]+)$/i', $key, $match) && $val=='Y') $publish_option->blogapis[$match[1]]->send_api = true;
                else if(preg_match('/^blogapi_category_([0-9]+)$/i', $key, $match)) $publish_option->blogapis[$match[1]]->category = $val;
                else if($key == 'send_twitter' && $val == 'Y') $publish_option->send_twitter = true;
            }

            if(count($publish_option->trackbacks)) foreach($publish_option->trackbacks as $key => $val) $oPublish->addTrackback($val['url'], $val['charset']);
            if(count($publish_option->blogapis)) foreach($publish_option->blogapis as $key => $val) if($val->send_api) $oPublish->addBlogApi($key, $val->category);

            $oPublish->setTwitter($publish_option->send_twitter);
            $oPublish->save();
            $var->publish_date_yyyymmdd = preg_replace("/[^0-9]/",'',$var->publish_date_yyyymmdd);
            if($var->subscription=='Y' && $var->publish_date_yyyymmdd) {
                $var->publish_date_hh = preg_replace("/[^0-9]/",'',$var->publish_date_hh);
                $var->publish_date_ii = preg_replace("/[^0-9]/",'',$var->publish_date_ii);
                $var->publish_date_hh = $var->publish_date_hh ? $var->publish_date_hh : 0;
                $var->publish_date_ii = $var->publish_date_ii ? $var->publish_date_ii : 0;
                $var->publish_date = sprintf("%s%02d%02d00",$var->publish_date_yyyymmdd, $var->publish_date_hh , $var->publish_date_ii);

                if($var->publish_date > date('YmdHis')){
                    $args->document_srl = $var->document_srl;
                    $args->module_srl = $this->module_srl;
                    $args->publish_date = $var->publish_date;

                    $output = executeQuery('upgletyle.deleteUpgletyleSubscriptionByDocumentSrl', $args);
                    $output = executeQuery('upgletyle.insertUpgletyleSubscription', $args);
                    if(!$output->toBool()) return $output;

                    // update module_srl for subscription
                    $args->module_srl = abs($this->module_srl) * -1;
					$args->category_srl = $var->category_srl;
                    $output = executeQuery('document.updateDocumentModule', $args);
                    if(!$output->toBool()) return $output;

                    $this->syncUpgletyleSubscriptionDate($this->module_srl);
                    $subscripted = true;
                }
            }

            if(!$subscripted) {
                executeQuery('upgletyle.deleteUpgletyleSubscriptionByDocumentSrl', $args);
                $oPublish->publish();
            }
        }

        function savePost($args) {
        	$oDocumentController = &getController('document');

            $args->module_srl = $this->module_srl;

            $output = $oDocumentController->insertDocument($args);
            return $output;
        }

        function updatePost($args){
            $oDocumentModel = &getModel('document');
            $oDocumentController = &getController('document');

            $oDocument = $oDocumentModel->getDocument($args->document_srl);
			if(!$args->module_srl) $args->module_srl = $oDocument->get('module_srl');
            if(!$args->category_srl) $args->category_srl = $oDocument->get('category_srl');
            if(!$oDocument->isExists()) return new BaseObject(-1,'msg_invalid_request');

            $output = $oDocumentController->updateDocument($oDocument, $args);
            return $output;
        }

        function insertPost($args) {
            $oDocumentController = &getController('document');

            $output = $oDocumentController->insertDocument($args);
            return $output;
        }

        function procUpgletylePostTrashRestore(){

			global $lang;

            $trash_srl = Context::get('trash_srl');
            if(preg_match('/^([0-9,]+)$/',$trash_srl)) $trashSrlList = explode(',',$trash_srl);
            else $trashSrlList = array($trash_srl);

			if(is_array($trashSrlList))
			{
				// begin transaction
				$oDB = &DB::getInstance();
				$oDB->begin();
				// eache restore method call in each classfile
				foreach($trashSrlList AS $key=>$value)
				{
					$oTrashModel = &getModel('trash');
					$output = $oTrashModel->getTrash($value);
					if(!$output->toBool()) return new BaseObject(-1, $output->message);

					//class file check
					$classPath = ModuleHandler::getModulePath($output->data->getOriginModule());
					if(!is_dir(FileHandler::getRealPath($classPath))) return new BaseObject(-1, 'not exist restore module directory');

					$classFile = sprintf('%s%s.admin.controller.php', $classPath, $output->data->getOriginModule());
					$classFile = FileHandler::getRealPath($classFile);
					if(!file_exists($classFile)) return new BaseObject(-1, 'not exist restore module class file');

					$oAdminController = &getAdminController($output->data->getOriginModule());
					if(!method_exists($oAdminController, 'restoreTrash')) return new BaseObject(-1, 'not exist restore method in module class file');

					$originObject = unserialize($output->data->getSerializedObject());
					$output = $oAdminController->restoreTrash($originObject);

					if(!$output->toBool())
					{
						$oDB->rollback();
						return new BaseObject(-1, $output->message);
					}
				}

				// restore object delete in trash box
				$oTrashAdminController = &getAdminController('trash');
				if(!$oTrashAdminController->_emptyTrash($trashSrlList)) {
					$oDB->rollback();
					return new BaseObject(-1, $lang->fail_empty);
				}
				$oDB->commit();
			}



            return $output;
        }


        function procUpgletylePostTrash(){
            $args = new stdClass();
            $trash_args = new stdClass();
            $document_srl = Context::get('document_srl');

            if(preg_match('/^([0-9,]+)$/',$document_srl)) $document_srls = explode(',',$document_srl);
            else $document_srls = array($document_srl);

            $oDocumentController = &getController('document');
            $oDocumentModel = &getModel('document');
            $oCommentController = &getController('comment');

            $oDB = &DB::getInstance();
            $oDB->begin();

            for($i=0,$c=count($document_srls);$i<$c;$i++) {
                unset($args);
            $args = new stdClass();
                $args->document_srl = $document_srls[$i];
                $oDocument = $oDocumentModel->getDocument($args->document_srl);

                // if subscription
                if($oDocument->get('module_srl')<0){
                    $args->module_srl = abs($this->module_srl);
                    $oDocument->add('module_srl',$args->module_srl);
                    $output = executeQuery('document.updateDocumentModule', $args);
                    $output = $this->deletePostSubscription($args->document_srl);
                    unset($args->module_srl);
                }

                $output = $oDocumentController->moveDocumentToTrash($args);
                if(!$output->toBool()){
                     return new BaseObject(-1, 'fail_to_trash');
                }else{
                    $obj = $oDocument->getObjectVars();
                    $trigger_output = ModuleHandler::triggerCall('document.updateDocument', 'after', $obj);
                    if(!$trigger_output->toBool()) {
                        $oDB->rollback();
                        return $trigger_output;
                    }
                }

                // TO DO : move DocumentController
                unset($trash_args);
            $trash_args = new stdClass();
                $trash_args->document_srls = $document_srls[$i];
                $trash_args->module_srl = 0;
                $output = executeQuery('comment.updateCommentModule', $trash_args);
                if(!$output->toBool()){
                    $oDB->rollback();
                    return new BaseObject(-1, 'fail_to_trash');
                }

                $output = executeQuery('trackback.updateTrackbackModule', $trash_args);
                if(!$output->toBool()){
                    $oDB->rollback();
                    return new BaseObject(-1, 'fail_to_trash');
                }


            }

            $oDB->commit();
            $msg_code = 'success_trashed';
            $this->setMessage($msg_code);
        }

		function procUpgletylePostSettingToggle(){
            $args = new stdClass();
            $document_srl = Context::get('document_srl');
            $type = Context::get('type');
			
			$oDocument = &getModel('document');
			$document_info = $oDocument->getDocument($document_srl);

            $allow_comment = ($document_info->allowComment())? 'ALLOW' : 'DENY';
            $allow_trackback = ($document_info->allowTrackback())? 'Y' : 'N';
            $set_allow_comment = ($document_info->allowComment())? 'DENY' : 'ALLOW';
            $set_allow_trackback = ($document_info->allowTrackback())? 'N' : 'Y';

			if($type == 'secret'){
				$set_secret = ($document_info->isSecret())? 'N' : 'Y';
				$this->setUpgletylePostItemsSecret(array($document_srl), $set_secret);
			}
			elseif($type == 'comment'){
				$args->allow_trackback = $allow_trackback;
				$args->commentStatus = $set_allow_comment;
				$args->document_srl = $document_srl;
				$args->module_srl = $this->module_srl;
				$output = executeQuery('document.updateDocumentsAllowCommentTrackback',$args);
			}
			elseif($type == 'trackback'){
				$args->allow_trackback = $set_allow_trackback;
				$args->commentStatus = $allow_comment;
				$args->document_srl = $document_srl;
				$args->module_srl = $this->module_srl;
				$output = executeQuery('document.updateDocumentsAllowCommentTrackback',$args);
			}
		}

        function deletePostSubscription($document_srl){
            $args = new stdClass();
            $args->document_srl = $document_srl;
            $output = executeQuery('upgletyle.deleteUpgletyleSubscriptionByDocumentSrl', $args);

            // sync to upgletyle
            $this->syncUpgletyleSubscriptionDate($module_srl);

            return $output;
        }

        function syncUpgletyleSubscriptionDate($module_srl){
            $args = new stdClass();
            $oUpgletyleModel = &getModel('upgletyle');
            $output = $oUpgletyleModel->getSubscriptionMinPublishDate($module_srl);

            if($output->data && $output->data->publish_date){
                $args->subscription_date = $output->data->publish_date;
            }else{
                $args->subscription_date = '';
            }
            $output = $this->updateUpgletyleInfo($module_srl,$args);
        }


        function procUpgletylePostDelete(){
			global $lang;

            $trash_srl = Context::get('trash_srl');
            if(preg_match('/^([0-9,]+)$/',$trash_srl)) $trashSrlList = explode(',',$trash_srl);
            else $trashSrlList = array($trash_srl);
            if(count($trashSrlList)<1) return new BaseObject(-1,'msg_invalid_request');

			$oTrashAdminController = &getAdminController('trash');

			//module relation data delete...
			$output = $oTrashAdminController->_relationDataDelete(false, $trashSrlList);
			if(!$output->toBool()) return new BaseObject(-1, $output->message);
			if(!$oTrashAdminController->_emptyTrash($trashSrlList)) return new BaseObject(-1, $lang->fail_empty);

            $this->setMessage('success_deleted');
        }

        function deletePost($document_srl, $is_admin=false){
            $document_srl = is_array($document_srl) ? $document_srl : array($document_srl);

            // delete document
            $oDocumentController = &getController('document');

            $oDB = &DB::getInstance();
            $oDB->begin();
            for($i=0,$c=count($document_srl);$i<$c;$i++) {
                $output = $oDocumentController->deleteDocument($document_srl[$i], $is_admin);
                if(!$output->toBool()) return new BaseObject(-1, 'fail_to_delete');
            }
            $oDB->commit();
            return $output;
        }

        function triggerInsertComment(&$obj){
            $args = new stdClass();
            $module_info = Context::get('module_info');
            if($module_info->module != 'upgletyle') return new BaseObject();
            if(!$obj->comment_srl) return new BaseObject();

            $args->module_srl = $module_info->module_srl;
            $args->nick_name = $obj->nick_name;
            $args->member_srl = $obj->member_srl;
            $args->homepage = $obj->homepage;
            $args->comment_count = 1;
            $this->updateUpgletyleSupporter($args);
            return new BaseObject();
        }

        function triggerDeleteComment(&$obj){
            $args = new stdClass();
            $module_info = Context::get('module_info');
            if($module_info->module != 'upgletyle') return new BaseObject();
            if(!$obj->comment_srl) return new BaseObject();

            $args->module_srl = $module_info->module_srl;
            $args->nick_name = $obj->nick_name;
            $args->member_srl = $obj->member_srl;
            $args->homepage = $obj->homepage;
            $args->comment_count = -1;
            $this->updateUpgletyleSupporter($args);

            return new BaseObject();
        }

        function triggerInsertTrackback(&$obj){
            $args = new stdClass();
            $module_info = Context::get('module_info');
            if($module_info->module != 'upgletyle') return new BaseObject();
            if(!$obj->trackback_srl) return new BaseObject();

            $args->module_srl = $module_info->module_srl;
            $args->nick_name = $obj->blog_name;
            $args->member_srl = 0;
            $args->homepage = $obj->url;
            $args->trackback_count = 1;
            $this->updateUpgletyleSupporter($args);

            return new BaseObject();
        }

        function triggerDeleteTrackback(&$obj){
            $args = new stdClass();
            $module_info = Context::get('module_info');
            if($module_info->module != 'upgletyle') return new BaseObject();
            if(!$obj->trackback_srl) return new BaseObject();

            $args->module_srl = $module_info->module_srl;
            $args->nick_name = $obj->blog_name;
            $args->member_srl = 0;
            $args->homepage = $obj->url;
            $args->trackback_count = -1;
            $this->updateUpgletyleSupporter($args);

            return new BaseObject();
        }

        function updateUpgletyleSupporter($obj){
            $args = new stdClass();
            $oMemberModel = &getModel('member');

            $args->module_srl = $obj->module_srl;
            if($obj->member_srl) $args->member_srl = $obj->member_srl;
            else if($obj->nick_name) $args->nick_name = $obj->nick_name;
            else if($obj->homepage) $args->homepage = $obj->homepage;
            $args->regdate = date("Ym");

            $output = executeQuery('upgletyle.getUpgletyleSupporter', $args);
            $sup = $output->data;

            $args->member_srl = $obj->member_srl;
            if($obj->member_srl) {
                $member_info = $oMemberModel->getMemberInfoByMemberSrl($obj->member_srl);
                $args->nick_name = $member_info->nick_name;
                if($member_info->blog) $args->homepage = $member_info->blog;
                else $args->homepage = $member_info->homepage;
            } else {
                $args->nick_name = $obj->nick_name;
                $args->homepage = $obj->homepage;
            }
            $args->comment_count = $sup->comment_count+$obj->comment_count;
            $args->trackback_count = $sup->trackback_count+$obj->trackback_count;
            $args->guestbook_count = $sup->guestbook_count+$obj->guestbook_count;
            $args->total_count = $args->comment_count+$args->trackback_count+$args->guestbook_count;

            if($sup->textyle_supporter_srl) {
                $args->textyle_supporter_srl = $sup->textyle_supporter_srl;
                $output = executeQuery('upgletyle.updateUpgletyleSupporter',$args);
            } else {
                $args->textyle_supporter_srl = getNextSequence();
                $output = executeQuery('upgletyle.insertUpgletyleSupporter',$args);
            }

            return $output;
        }

        function procUpgletylePostItemsCategoryMove(){
            $document_srl = Context::get('document_srl');
            $category_srl = Context::get('category_srl');
            if(!$document_srl || !$category_srl) return new BaseObject(-1,'msg_invalid_request');

            if(preg_match('/^([0-9,]+)$/',$document_srl)) $document_srl = explode(',',$document_srl);
            else $document_srl = array($document_srl);

            $oDocumentModel = &getModel('document');
            $oDocumentAdminController = &getAdminController('document');

            // check temp saved documents
            $document_srls = array();
            $temp_saved_document_srls = array();
            $temp_saved_module_srl = 0;

            foreach($document_srl as $k => $v){
                $oDocument = $oDocumentModel->getDocument($v);
                if($oDocument->get('module_srl') == $this->module_srl){
                    $document_srls[] = $v;
                }else{
                    $temp_saved_document_srls[] = $v;
                    $temp_saved_module_srl = $oDocument->get('module_srl');
                }
            }

            // published document
            if(count($document_srls)>0){
                $oDocumentAdminController->moveDocumentModule($document_srls,$this->module_srl,$category_srl);
            }

            // temp saved document
            if(count($temp_saved_document_srls)>0){
                $oDocumentAdminController->moveDocumentModule($temp_saved_document_srls,$temp_saved_module_srl,$category_srl);
            }

        }

        function procUpgletylePostItemsSetSecret(){
            $document_srl = Context::get('document_srl');
            $set_secret = Context::get('set_secret');
            if(!$document_srl) return new BaseObject(-1,'msg_invalid_request');
            $set_secret = $set_secret=='Y'?'Y':'N';

            if(preg_match('/^([0-9,]+)$/',$document_srl)) $document_srl = explode(',',$document_srl);
            else $document_srl = array($document_srl);

            $output = $this->setUpgletylePostItemsSecret($document_srl,$set_secret);
            return $output;
        }

        function setUpgletylePostItemsSecret($document_srls,$set_secret='Y')
		{
			$oDB = &DB::getInstance();
			$oDB->begin();

			$oDocumentModel = getModel('document');
			$oDocumentController = getController('document');

			$documentList = $oDocumentModel->getDocuments($document_srls);

			$status = NULL;
			if($set_secret == 'Y')
			{
				$status = $oDocumentModel->getConfigStatus('secret');
			}
			else
			{
				$status = $oDocumentModel->getConfigStatus('public');
			}

			if(is_array($documentList))
			{
				foreach($documentList AS $key=>$oDocument)
				{
					$obj = $oDocument->getObjectVars();
					$obj->status = $status;

					$output = $oDocumentController->updateDocument($oDocument, $obj);
					if(!$output->toBool())
					{
                        $oDB->rollback();
						return $output;
					}
				}
			}
			$oDB->commit();

            return $output;
        }

        function procUpgletylePostItemsAllowCommentTrackback(){
            $args = new stdClass();
            $var = Context::getRequestVars();
            $allow_comment = $var->allow_comment!='Y'?'N':'Y';
            $allow_trackback = $var->allow_trackback!='Y'?'N':'Y';
            $document_srl = $var->document_srl;

            if(preg_match('/^([0-9,]+)$/',$document_srl)) $document_srl = explode(',',$document_srl);
            else $document_srl = array($document_srl);

            $args->allow_comment = $allow_comment;
            $args->trackback = $allow_trackback;
            $args->document_srl = join(',',$document_srl);
            $args->module_srl = $this->module_srl;
            $output = executeQuery('document.updateDocumentsAllowCommentTrackback',$args);
            return $output;
        }


        /**
         * @brief publish subscripted post 
         **/
        function publishSubscriptedPost($module_srl){
            $args = new stdClass();
            $now = date('YmdHis');
            $oUpgletyleModel = &getModel('upgletyle');

            $args->module_srl = $module_srl;
            $args->less_publish_date = $now;
            $output = $oUpgletyleModel->getSubscription($args);
            $published = false;
            if($output->data){
                foreach($output->data as $k => $v){
                    // publish
                    if($v->publish_date <= $now){
                        $this->_updatePublishPost($v->document_srl,$v->publish_date,$module_srl);
                        $published = true;
                    }
                }
            }

            if($published){
                $this->_deleteSubscription($module_srl,$now);
                $this->syncUpgletyleSubscriptionDate($module_srl);
            }
        }

        function _updatePublishPost($document_srl,$publish_date,$module_srl){
            $args = new stdClass();
            $oUpgletyleModel = &getModel('upgletyle');

            $args->module_srl = $module_srl;
            $args->document_srl = $document_srl;
            $args->list_order =  getNextSequence() * -1;
            $args->update_order = $args->list_order;
            $args->regdate = $publish_date;

            $output = executeQuery('document.updateDocumentOrder',$args);
            if(!$output->toBool()) return $output;

            $oPublish = $oUpgletyleModel->getPublishObject($module_srl, $document_srl);
            $oPublish->publish();
        }

        function _deleteSubscription($module_srl,$less_publish_date){
            $args = new stdClass();
            $args->module_srl = $module_srl;
            $args->publish_date = $less_publish_date;
            $output = executeQuery('upgletyle.deleteUpgletyleSubscriptionByPublishDate',$args);
            return $output;

        }

        function procUpgletyleConfigPostwriteInsert(){
            $args = new stdClass();
            $oEditorModel = &getModel('editor');
            $oModuleController = &getController('module');

            if(in_array(strtolower('dispUpgletyleToolConfigPostwrite'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');

            $vars = Context::getRequestVars();

            // Older settings forms send the selected skin in etc_post_editor_skin.
            $skin = !empty($vars->post_editor_skin) ? $vars->post_editor_skin : (isset($vars->etc_post_editor_skin) ? $vars->etc_post_editor_skin : null);
            $args->post_editor_skin = getModel('upgletyle')->resolvePostEditorSkin($skin);
            $args->post_use_prefix = $vars->post_use_prefix =='Y' ? 'Y' : 'N';
            $args->post_use_suffix = $vars->post_use_suffix =='Y' ? 'Y' : 'N';
            $args->post_prefix = $vars->post_prefix;
            $args->post_suffix = $vars->post_suffix;
			$args->module_srl = $this->module_srl;
            $output = executeQuery('upgletyle.updateUpgletyleWriteConfig',$args);
            if(!$output->toBool()) return $output;

            $editor_config = $oEditorModel->getEditorConfig($this->module_srl);

            $editor_config->editor_skin = $args->post_editor_skin;
            $editor_config->content_font = $vars->font_family;
            if($editor_config->content_font) {
                $font_list = array();
                $fonts = explode(',',$editor_config->content_font);
                for($i=0,$c=count($fonts);$i<$c;$i++) {
                    $font = trim(str_replace(array('"','\''),'',$fonts[$i]));
                    if(!$font) continue;
                    $font_list[] = $font;
                }
                if(count($font_list)) $editor_config->content_font = '"'.implode('","',$font_list).'"';
            }
            $editor_config->content_font_size = $vars->font_size;

            $oModuleController->insertModulePartConfig('editor',$this->module_srl,$editor_config);
			
            $this->setMessage('success_updated');
			$returnUrl = Context::get('success_return_url') ? Context::get('success_return_url') : getNotEncodedUrl('', 'mid', Context::get('mid'), 'act', 'dispUpgletyleToolConfigPostwrite','vid',Context::get('vid'));
			$this->setRedirectUrl($returnUrl);

        }

	    /**
		 * @brief Delete Comments: for backward-compatibility
		 */
		function procUpgletyleDeleteComment() {
			$this->procUpgletyleCommentDelete();
		}

        /**
         * @brief upgletyle comment delete
         **/
        function procUpgletyleCommentDelete() {
            $comment_srl = Context::get('comment_srl');
            if(!$comment_srl) return $this->doError('msg_invalid_request');

            $oCommentController = &getController('comment');

            $output = $oCommentController->deleteComment($comment_srl, $this->grant->manager);
            if(!$output->toBool()) return $output;

            $this->add('comment_srl', $comment_srl);
            $this->add('document_srl', $output->get('document_srl'));
            $this->setMessage('success_deleted');
        }

        /**
         * @brief upgletyle colorset modify
         **/
        function procUpgletyleColorsetModify() {
            $oUpgletyleModel = &getModel('upgletyle');
            $myupgletyle = $oUpgletyleModel->getMemberUpgletyle();
            if(!$myupgletyle->isExists()) return new BaseObject(-1, 'msg_not_permitted');

            $colorset = Context::get('colorset');
            if(!$colorset) return new BaseObject(-1,'msg_invalid_request');

            $this->updateUpgletyleColorset($myupgletyle->getModuleSrl(), $colorset);

            $this->setTemplatePath($this->module_path.'tpl');
            $this->setTemplateFile('move_myupgletyle');
        }

        /**
         * @brief upgletyle delete tag
         **/
        function procUpgletyleTagDelete(){
            $args = new stdClass();
            $selected_tag = trim(Context::get('selected_tag'));
            if(!$selected_tag) return new BaseObject(-1,'msg_invalid_request');

            // get document_srl
            $args->tag = $selected_tag;
            $args->module_srl = $this->module_srl;

            $oTagModel = &getModel('tag');
            $output = $oTagModel->getDocumentSrlByTag($args);
            $document_srl = array();
            if($output->data){
                foreach($output->data as $k => $v) $document_srl[] = $v->document_srl;
            }

            // delete tag table
            $output = executeQuery('tag.deleteTagByTag', $args);
            if(!$output->toBool()) return $output;

            $this->syncDocumentTags($document_srl);
        }


        /**
         * @brief upgletyle update tag
         * not good;;
         **/
        function procUpgletyleTagUpdate(){
            $args = new stdClass();
            $selected_tag = trim(Context::get('selected_tag'));
            $new_tag = trim(Context::get('tag'));

            if(!$selected_tag || !$new_tag) return new BaseObject(-1,'msg_invalid_request');

            // get document_srl
            $args->tag = $selected_tag;
            $args->module_srl = $this->module_srl;

            $oTagModel = &getModel('tag');
            $output = $oTagModel->getDocumentSrlByTag($args);
            $document_srl = array();
            if($output->data){
                foreach($output->data as $k => $v) $document_srl[] = $v->document_srl;
            }

            // delete tag table
            $output = executeQuery('tag.deleteTagByTag', $args);
            if(!$output->toBool()) return $output;

            $args->tag = $new_tag;
            $has_tag_document_srl = array();
            $output = $oTagModel->getDocumentSrlByTag($args);
            if($output->data){
                foreach($output->data as $k => $v) $has_tag_document_srl[] = $v->document_srl;
            }

            for($i=0,$c=count($document_srl);$i<$c;$i++){
                $args->document_srl = $document_srl[$i];

                // already has
                if(in_array($args->document_srl,$has_tag_document_srl)) continue;

                $args->tag_srl = getNextSequence();
                $args->tag = $new_tag;
                $output = executeQuery('tag.insertTag', $args);
            }

            // sync documents table
            $this->syncDocumentTags($document_srl);
            $this->add('selected_tag',$new_tag);
        }

        /**
         * @brief sync documents table tags
         **/
        function syncDocumentTags($document_srls){
            $args = new stdClass();
            $args->document_srl = join(',',$document_srls);
            $output = executeQueryArray('tag.getAllTagList', $args);

            $tags = array();
            if($output->data){
                foreach($output->data as $k => $v){
                    if(!is_array($tags[$v->document_srl])) $tags[$v->document_srl] = array();
                    $tags[$v->document_srl][] = $v->tag;
                }
            }

            unset($args);
            $args = new stdClass();
            for($i=0,$c=count($document_srls);$i<$c;$i++){
                $args->document_srl = $document_srls[$i];
                if(is_array($tags[$args->document_srl])) $args->tags = join(',',$tags[$args->document_srl]);
                else $args->tags = "";
                $output = executeQuery('document.updateDocumentTags', $args);
            }
        }

        /**
         * @brief content tag modify
         **/
        function procUpgletyleContentTagModify(){
            $req = Context::getRequestVars();

            $oDocumentModel = &getModel('document');

            $oDocumentController = &getController('document');
            $oDocument = $oDocumentModel->getDocument($req->document_srl);
            $oDocument->add('tags',$req->upgletyle_content_tag);
            $obj = $oDocument->getObjectVars();

            $output = $oDocumentController->updateDocument($oDocument, $obj);
            $this->setMessage('success_updated');
        }

        function procUpgletyleToolLayoutConfigSkin() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_is_not_administrator');
            $oModuleModel = &getModel('module');
            $oModuleController = &getController('module');
            $oUpgletyleModel = &getModel('upgletyle');

            if(in_array(strtolower('dispUpgletyleToolLayoutConfigSkin'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');

            $skin = Context::get('skin');
            if(!$oUpgletyleModel->getInstalledSkinPath($this->module_srl,$skin)) return new BaseObject(-1,'msg_invalid_request');

            $module_info  = $oModuleModel->getModuleInfoByModuleSrl($this->module_srl);
            $module_info->skin = $skin;
            $output = $oModuleController->updateModule($module_info);
            if(!$output->toBool()) return $output;

            FileHandler::removeDir($this->module_path.'custom_skins/'.(int)$this->module_srl.'/');
        }

        function procUpgletyleToolLayoutConfigMobileSkin() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_is_not_administrator');
            $oModuleModel = &getModel('module');
            $oModuleController = &getController('module');
            $oUpgletyleModel = &getModel('upgletyle');

            if(in_array(strtolower('dispUpgletyleToolLayoutConfigMobileSkin'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');
            $mskin = Context::get('mskin');

			$module_srls = array($this->module_srl);
			/*
			$args->site_srl = $this->site_srl;
			$output = executeQueryArray('upgletyle.getExtraMenuModuleSrls',$args);
			if($output->toBool() && $output->data){
				foreach($output->data as $data){
					$module_srls[] = $data->module_srl;
				}
			}
			*/

			if(!$mskin){
				$use_mobile = 'N';
			}else{
				$use_mobile = 'Y';
				if($mskin && !is_dir($this->module_path.'m.skins/'.$mskin)) return new BaseObject();
			}

			foreach($module_srls as $module_srl){
				unset($module_info);
				$module_info  = $oModuleModel->getModuleInfoByModuleSrl($this->module_srl);
				$module_info->mskin = $mskin;

				$module_info->module_srl = $module_srl;
				$module_info->site_srl = $this->site_srl;
				$module_info->use_mobile = $use_mobile;
				$module_info->is_mskin_fix = 'Y';
				$module_info->mskin = $mskin;
				$output = $oModuleController->updateModule($module_info);
			}
        }

        function procUpgletyleToolLayoutResetConfigSkin() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_is_not_administrator');
            $oModuleModel = &getModel('module');
            $module_info  = $oModuleModel->getModuleInfoByModuleSrl($this->module_srl);
            $skin = $module_info->skin;

            $this->resetSkin($this->module_srl,$skin);
        }

        function resetSkin($module_srl,$skin=null){
            if(VirtualSite::validNumber($module_srl) && $module_srl)
                FileHandler::removeDir($this->module_path.'custom_skins/'.(int)$module_srl.'/');
        }


        function procUpgletyleToolLayoutConfigEdit() {
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_is_not_administrator');
            if(in_array(strtolower('dispUpgletyleToolLayoutConfigEdit'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');

            $oUpgletyleModel = &getModel('upgletyle');
            $skin_path = $oUpgletyleModel->getEditableSkinPath($this->module_srl);
            if(!$skin_path) return new BaseObject(-1,'msg_upgletyle_file_save_failed');

            $skin_file_list = $oUpgletyleModel->getUpgletyleUserSkinFileList($this->module_srl);
            $form = Context::getAll();
            foreach($skin_file_list as $file){
                $field = 'skin_' . bin2hex($file);
                if (!isset($form->$field)) $field = $file;
                if (!isset($form->$field)) continue;
                $content = $form->$field;
                if ($content === file_get_contents($skin_path.$file)) continue;
                if (!is_string($content) || $this->_checkDisabledFunction($content)) return new BaseObject(-1,'msg_used_disabled_function');
                if (!$this->writeSkinFile($skin_path.$file, $content)) return new BaseObject(-1, 'msg_upgletyle_file_save_failed');
            }
        }

        private function writeSkinFile($path, $content) {
            $dir = realpath(dirname($path));
            if (!$dir || !is_writable($dir) || (file_exists($path) && !is_writable($path))) return false;
            $temp = tempnam($dir, '.upgletyle-');
            if ($temp === false) return false;
            $mode = is_file($path) ? (fileperms($path) & 0777) : 0644;
            if (dirname($temp) === $dir && file_put_contents($temp, $content) === strlen($content)
                && chmod($temp, $mode) && rename($temp, $path)) {
                FileHandler::invalidateOpcache($path);
                return true;
            }
            unlink($temp);
            return false;
        }

        function procUpgletyleToolUserImageUpload(){
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_is_not_administrator');
            if (!$this->module_srl) return new BaseObject(-1, 'msg_invalid_request');
            $image = Context::get('user_image');
            if (!isset($image['error']) || $image['error'] != UPLOAD_ERR_OK || !is_uploaded_file($image['tmp_name']))
                return new BaseObject(-1, 'msg_upgletyle_file_save_failed');
            if(!preg_match('/^[a-z0-9_-]+\.(gif|jpe?g|png)$/iD',$image['name']) || !@getimagesize($image['tmp_name'])) return new BaseObject(-1,'msg_invalid_request');

            $oUpgletyleModel = &getModel('upgletyle');
            $user_image_path = sprintf('%suser_images/',$oUpgletyleModel->getUpgletylePath($this->module_srl));
            if(!is_dir($user_image_path)) FileHandler::makeDir($user_image_path);

            $filename = strtolower($image['name']);
            if($filename != urlencode($filename)){
                $ext = substr(strrchr($filename,'.'),1);
                $filename = sprintf('%s.%s', md5($filename), $ext);
            }

            if (!move_uploaded_file($image['tmp_name'], $user_image_path . $filename)) return new BaseObject(-1, 'msg_upgletyle_file_save_failed');

            Context::set('msg',Context::getLang('success_upload'));
            $this->setTemplatePath($this->module_path.'tpl');
            $this->setTemplateFile("top_refresh.html");
        }

        function procUpgletyleToolUserImageDelete(){
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_is_not_administrator');
            if(!$this->module_srl) exit();
            $filename = Context::get('filename');
            if(!is_string($filename) || !preg_match('/^[a-z0-9_-]+\.(gif|jpe?g|png)$/iD',$filename)) return new BaseObject(-1,'msg_invalid_request');

            $oUpgletyleModel = &getModel('upgletyle');
            $user_image_path = sprintf('%suser_images/',$oUpgletyleModel->getUpgletylePath($this->module_srl));

            if (file_exists($user_image_path . $filename) && !FileHandler::removeFile($user_image_path . $filename))
                return new BaseObject(-1, 'msg_upgletyle_file_save_failed');
            $this->setMessage('success_deleted');
        }

         function procUpgletyleToolUserSkinExport(){
            if(!$this->module_srl) return new BaseObject('-1','msg_invalid_request');

            $oUpgletyleModel = &getModel('upgletyle');
            $skin_path = FileHandler::getRealPath($oUpgletyleModel->getInstalledSkinPath($this->module_srl));

            $tar_list = FileHandler::readDir($skin_path,'/(\.css|\.html|\.htm|\.js)$/');

            $img_list = FileHandler::readDir($skin_path."img",'/(\.png|\.jpeg|\.jpg|\.gif|\.swf)$/');
            for($i=0,$c=count($img_list);$i<$c;$i++) $tar_list[] = 'img/' . $img_list[$i];

            $userimages_list = FileHandler::readDir($skin_path."user_images",'/(\.png|\.jpeg|\.jpg|\.gif|\.swf)$/');
            for($i=0,$c=count($userimages_list);$i<$c;$i++) $tar_list[] = 'user_images/' . $userimages_list[$i];

            require_once(_XE_PATH_.'libs/tar.class.php');
            chdir($skin_path);
            $tar = new tar();

            $replace_path = getNumberingPath($this->module_srl,3);
            foreach($tar_list as $key => $file) $tar->addFile($file,$replace_path,'__TEXTYLE_SKIN_PATH__');

            $stream = $tar->toTarStream();
            $filename = 'UpgletyleUserSkin_' . date('YmdHis') . '.tar';
            header("Cache-Control: ");
            header("Pragma: ");
            header("Content-Type: application/x-compressed");
            header("Last-Modified: " . gmdate("D, d M Y H:i:s") . " GMT");
            header('Content-Disposition: attachment; filename="'. $filename .'"');
            header("Content-Transfer-Encoding: binary\n");
            echo $stream;

            Context::close();
            exit();
         }

         function procUpgletyleToolUserSkinImport(){
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_is_not_administrator');

            if(!$this->module_srl) return new BaseObject('-1','msg_invalid_request');

            // check upload
            if(!Context::isUploaded()) return new BaseObject('-1','msg_invalid_request');
            $file = Context::get('file');
            if(!is_uploaded_file($file['tmp_name'])) return new BaseObject('-1','msg_invalid_request');
            if(!preg_match('/\.(tar)$/i', $file['name'])) return new BaseObject('-1','msg_invalid_request');


            $oUpgletyleModel = &getModel('upgletyle');
            if(!class_exists('PharData') || filesize($file['tmp_name']) > 8388608) return new BaseObject(-1,'msg_invalid_request');
            $path = tempnam(sys_get_temp_dir(), 'upgletyle-');
            if(!$path) return new BaseObject(-1,'msg_invalid_request');
            $archive = $path.'.tar';
            unlink($path);
            if(!move_uploaded_file($file['tmp_name'], $archive)) return new BaseObject(-1,'msg_invalid_request');
            $files = array();
            try {
                $tar = new PharData($archive);
                $total = 0;
                foreach(new RecursiveIteratorIterator($tar) as $entry) {
                    $name = substr($entry->getPathname(), strlen('phar://'.$archive.'/'));
                    if($entry->isLink() || !preg_match('~^(?:[a-z0-9_-]+\.(?:html?|css|js)|(?:img|user_images)/[a-z0-9_-]+\.(?:gif|jpe?g|png))$~iD',$name))
                        throw new RuntimeException();
                    $total += $entry->getSize();
                    if(count($files) >= 512 || $total > 16777216) throw new RuntimeException();
                    $files[$name] = file_get_contents($entry->getPathname());
                    if($files[$name] === false) throw new RuntimeException();
                }
            } catch(Exception $e) {
                unlink($archive);
                return new BaseObject(-1,'msg_invalid_request');
            }
            unlink($archive);
            if(empty($files['upgletyle.html'])) return new BaseObject(-1,'msg_invalid_request');
            $skin_path = $oUpgletyleModel->getEditableSkinPath($this->module_srl);
            if(!$skin_path) return new BaseObject(-1,'msg_upgletyle_file_save_failed');
            foreach($files as $name=>$contents) {
                FileHandler::makeDir(dirname($skin_path.$name));
                $contents = str_replace('__TEXTYLE_SKIN_PATH__',getNumberingPath($this->module_srl,3),$contents);
                if(!$this->writeSkinFile($skin_path.$name, $contents))
                    return new BaseObject(-1,'msg_upgletyle_file_save_failed');
            }

            $this->setMessage('success_updated');
			$returnUrl = getNotEncodedUrl('', 'mid', 'upgletyle', 'act', 'dispUpgletyleToolLayoutConfigEdit','vid',Context::get('vid'));
			$this->setRedirectUrl($returnUrl);
        }

		function procUpgletylePluginToggle() {
            $plugin = Context::get('plugin');
            if(!VirtualSite::administrator(true) || !$this->isInstalledUpgletylePlugin($plugin)) return new BaseObject(-1,'msg_not_permitted');
            $config = getModel('module')->getModulePartConfig($plugin,$this->module_srl);
            if(!$config) $config = new stdClass();
            $config->activated = empty($config->activated);
            return getController('module')->insertModulePartConfig($plugin,$this->module_srl,$config);
        }

        function procUpgletyleWidgetConfigSave(){
            if(!VirtualSite::administrator(true)) return new BaseObject(-1,'msg_is_not_administrator');
			$args = new stdClass();

			$list_order_group = explode("|@|",Context::get('list_order'));
			if(count($list_order_group) != 3) return new BaseObject(-1, 'msg_invalid_request');

			$article_top = explode(",",$list_order_group[0]);
			if(!is_array($article_top) || !$article_top) $article_top = array();

			$article_bottom = explode(",",$list_order_group[1]);
			if(!is_array($article_bottom) || !$article_bottom) $article_bottom = array();

			$i = count($article_top);
			foreach($article_top as $val)
			{
				if(!trim($val)) continue;
				$tmp = explode("/",$val);
				$_plugin_info = new stdClass();
				$_plugin_info->plugin = $tmp[0]; $_plugin_info->act = $tmp[1]; 
				$_plugin_info->type = $tmp[2];  $_plugin_info->list_order = $i--; 
				$plugin_info[] = $_plugin_info;
			}

			$i = 0;
			foreach($article_bottom as $val)
			{
				if(!trim($val)) continue;
				$tmp = explode("/",$val);
				$_plugin_info = new stdClass();
				$_plugin_info->plugin = $tmp[0]; $_plugin_info->act = $tmp[1];
				$_plugin_info->type = $tmp[2]; $_plugin_info->list_order = --$i; 
				$plugin_info[] = $_plugin_info;
			}

			//Delete all database by module_srl
            $args->module_srl = $this->module_info->module_srl;
            $output = executeQuery('upgletyle.deleteUpgletyleWidget', $args);
			if(!$output->toBool()) return $output;

			//Insert database again
			foreach($plugin_info as $args)
			{
				$args->module_srl = $this->module_info->module_srl;
				$output = executeQuery('upgletyle.insertUpgletyleWidget', $args);
				if(!$output->toBool()) return $output;
			}
			$this->setMessage('success_saved');
		}



        function _checkDisabledFunction($str){
            if(preg_match('!<\?.*\?>!is',$str,$match)) return true;

            $disabled = array(
                    // file
                    'fopen','link','unlink','popen','symlink','touch','readfile','rmdir','mkdir','rename','copy','delete','file_get_contents','file_put_contents','tmpname','parse_ini_file'
                    // dir
                    ,'dir'
                   // database
                   ,'mysql','sqlite','PDO','cubird','ibase','pg_','_pconnect','_connect','oci'
                   // network /etc
                   ,'fsockopen','pfsockopen','shmop_','shm_','sem_','dl','ini_','php','zend','pear','header','create_function','call_*','imap','openlog','socket','ob_','cookie','eval','exec','shell_exec','passthru'
                   // XE
                   ,'filehandler','displayhandler','xehttprequest','context','getmodel','getcontroller','getview','getadminmodel','getadmincontroller','getadminview','getdbinfo','executequery','executequeryarray'
            );
            unset($match);

            $disabled = '/('.implode('|', $disabled).')/i';
            preg_match_all('!<\!--@(.*?)-->!is', $str, $match1);
            preg_match_all('/ ([^(^ ]*) ?\(/i', ' '.join(' ',$match1[1]),$match_func1);
            preg_match_all('/{([^{]*)}/i',$str,$match2);
            preg_match_all('/ ([^(^ ]*) ?\(/i', ' '.join(' ',$match2[1]),$match_func2);
            $match1 = array_unique($match_func1[1]);
            $match2 = array_unique($match_func2[1]);
            preg_match($disabled, implode('|', $match1), $matches1);
            preg_match($disabled, implode('|', $match2), $matches2);

            if(count($matches1) || count($matches2)) return true;

            return false;
        }

        /**
         * @brief upgletyle update browser title
         **/
        function updateUpgletyleBrowserTitle($module_srl, $browser_title) {
            $args = new stdClass();
            $args->module_srl = $module_srl;
            $args->browser_title = $browser_title;
            return executeQuery('upgletyle.updateUpgletyleBrowserTitle', $args);
        }
        function procUpgletyleEnableRss() {
            $oUpgletyleModel = &getModel('upgletyle');
            $myupgletyle = $oUpgletyleModel->getMemberUpgletyle();
            if(!$myupgletyle->isExists()) return new BaseObject(-1,'msg_not_permitted');

            $oRssAdminController = &getAdminController('rss');
            $oRssAdminController->setRssModuleConfig($myupgletyle->getModuleSrl(), 'Y');
        }

        function procUpgletyleDisableRss() {
            $oUpgletyleModel = &getModel('upgletyle');
            $myupgletyle = $oUpgletyleModel->getMemberUpgletyle();
            if(!$myupgletyle->isExists()) return new BaseObject(-1,'msg_not_permitted');

            $oRssAdminController = &getAdminController('rss');
            $oRssAdminController->setRssModuleConfig($myupgletyle->getModuleSrl(), 'N');
        }


        /**
         * @brief action before module init
         **/
        function triggerModuleInitBefore(&$obj) {
            if (!in_array(Context::getRequestMethod(), array('GET', 'HEAD'), true)) return;
            $shortcut = Context::get('up_act');
            $site = Context::get('site_module_info');
            if (in_array($shortcut, array('up-admin', 'up-post', 'up-setup'), true) && empty($obj->act)) {
                $mid = $shortcut === 'up-setup' ? null : $this->getShortcutMid($site, $obj->mid);
                if ($mid) {
                    $act = $shortcut === 'up-post' ? 'dispUpgletyleToolPostManageWrite'
                        : (Context::get('is_logged') ? 'dispUpgletyleToolDashboard' : 'dispUpgletyleToolLogin');
                    $url = getNotEncodedSiteUrl($site->domain, '', 'mid', $mid, 'act', $act);
                } else {
                    $url = getNotEncodedSiteUrl(Context::getDefaultUrl(), '', 'module', 'admin', 'act', 'dispUpgletyleAdminList');
                }
                header('Location: ' . $url);
                Context::close();
                exit;
            }
            $this->_redirectToPermalink($obj);
        }

        private function getShortcutMid($site, $mid) {
            $model = getModel('module');
            if ($mid) {
                $blog = $model->getModuleInfoByMid($mid, $site->site_srl);
                return $blog && $blog->module === 'upgletyle' ? $blog->mid : null;
            }
            if (isset($site->module) && $site->module === 'upgletyle') return $site->mid;
            $blogs = $model->getMidList((object)array('site_srl' => $site->site_srl, 'module' => 'upgletyle'));
            if (!is_array($blogs)) return null;
            if (isset($blogs['upgletyle'])) return 'upgletyle';
            if (count($blogs) === 1) {
                $blog = reset($blogs);
                return $blog->mid;
            }
            return null;
        }

        private function _redirectToPermalink(&$obj) {
            if (!empty($obj->act) || (!empty($obj->module) && $obj->module !== 'upgletyle')) return;
            if (empty($obj->document_srl) && empty($obj->entry)) return;
            $legacy_date = !empty($obj->entry) && Context::get('p_year');
            if (!Context::isAllowRewrite() && !$legacy_date) return;

            $site = Context::get('site_module_info');
            if (!$obj->document_srl) {
                // Old date rules passed only an alias. Resolve it against the blog on this site.
                $mid = $obj->mid ? $obj->mid : $this->getShortcutMid($site, null);
                if (!$mid) return;
                $document_srl = getModel('document')->getDocumentSrlByAlias($mid, $obj->entry);
            } else {
                $document_srl = $obj->document_srl;
            }
            if (!$document_srl) return;
            $module = getModel('module')->getModuleInfoByDocumentSrl($document_srl);
            if (!$module || $module->module !== 'upgletyle' || $module->site_srl != $site->site_srl) return;

            $blog = getModel('upgletyle')->getUpgletyle($module->module_srl);
            $args = (object)array('mid' => $module->mid, 'domain' => $site->domain, 'document_srl' => $document_srl,
                'prefix' => $blog->getUserdefinedPermalink());
            $url = getModel('upgletyle')->getPermalinkUrl($blog->getPermalinkType(), $args);
            if ($legacy_date || parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== parse_url($url, PHP_URL_PATH)) {
                header('Location: ' . $url);
                Context::close();
                exit;
            }
            // The core checks the document's actual MID after this trigger has run.
            $obj->mid = $module->mid;
            $obj->document_srl = $document_srl;
            Context::set('mid', $obj->mid);
            Context::set('document_srl', $document_srl);
        }

        /**
         * @brief action forward apply layout
         **/
        function triggerDeleteModule(&$obj) {
            if(empty($obj->module_srl)) return new BaseObject(-1,'msg_invalid_request');
            $args = (object)array('module_srl'=>(int)$obj->module_srl);
            $row = executeQuery('upgletyle.getBlogRegistration',$args);
            if(!$row->toBool() || !$row->data) return $row;
            $draft = (object)array('module_srl'=>-abs($args->module_srl));
            foreach(array('document'=>'triggerDeleteModuleDocuments', 'comment'=>'triggerDeleteModuleComments',
                'tag'=>'triggerDeleteModuleTags', 'file'=>'triggerDeleteModuleFiles') as $module=>$method) {
                $r = getController($module)->$method($draft);
                if(!$r->toBool()) return $r;
            }
            if(!empty($obj->site_srl)) {
                $site = VirtualSite::lookup($obj->site_srl);
                if($site && $site->index_module_srl == $args->module_srl) foreach(array('deleteExtraMenus','deleteExport') as $query) {
                    $r = executeQuery('upgletyle.'.$query,(object)array('site_srl'=>$site->site_srl));
                    if(!$r->toBool()) return $r;
                }
            }
            foreach(array('deleteUpgletyleApis','deleteUpgletyleDenies','deleteUpgletyleGuestbook','deleteUpgletyleReferer','deleteRefererHostsByModule',
                'deleteUpgletyleSubscriptions','deleteUpgletyleSupporters','deleteBlogApiLogs','deletePublishLogs','deleteWidgetsByModule','deleteUpgletyle') as $query) {
                $r = executeQuery('upgletyle.'.$query,$args);
                if(!$r->toBool()) return $r;
            }
            FileHandler::removeDir(getModel('upgletyle')->getUpgletylePath($args->module_srl));
            FileHandler::removeDir($this->module_path.'custom_skins/'.(int)$args->module_srl.'/');
            return $r;
        }

        /**
         * @brief action forward apply layout
         **/
        function triggerApplyLayout(&$oModule) {
            if(!$oModule || $oModule->getLayoutFile()=='popup_layout.html') return new BaseObject();

            if(Context::get('module')=='admin') return new BaseObject();

            if(in_array(Context::getRequestMethod(),array('XMLRPC','JSON'))) return new BaseObject();

			if($oModule->act == 'dispMemberLogout') return new BaseObject();

            $site_module_info = Context::get('site_module_info');
            if(!$site_module_info || !$site_module_info->site_srl || $site_module_info->mid != $this->upgletyle_mid) return new BaseObject();

            $oModuleModel = &getModel('module');
            $xml_info = $oModuleModel->getModuleActionXml('upgletyle');
            if($oModule->mid == $this->upgletyle_mid && isset($xml_info->action->{$oModule->act})) return new BaseObject();

            $oUpgletyleModel = &getModel('upgletyle');
            $oUpgletyleView = &getView('upgletyle');

            Context::set('layout',null);

            if($oUpgletyleModel->isAttachedMenu($oModule->act)) {
                $oUpgletyleView->initTool($oModule, true);
            } else {
				if(Mobile::isFromMobilePhone())
				{
					$oUpgletyleView = &getMobile('upgletyle');
				}
                $oUpgletyleView->initService($oModule, true);
            }
            return new BaseObject();
        }

        /**
         * @brief insert referer
         **/
        function insertReferer($oDocument) {
            $args = new stdClass();
            $uArgs = new stdClass();
            if($_SESSION['upgletyleReferer'][$oDocument->document_srl]) return;
            $_SESSION['upgletyleReferer'][$oDocument->document_srl] = true;
            $referer = $_SERVER['HTTP_REFERER'];
            if(!$referer) return;

            $_url = parse_url(Context::getRequestUri());
            $url_info = parse_url($referer);
            if($_url['host']==$url_info['host']) return;

            $args->module_srl = $oDocument->get('module_srl');
            $args->document_srl = $oDocument->get('document_srl');
            $args->regdate = date("Ymd");
            $args->host = $url_info['host'];
            $output = executeQuery('upgletyle.getRefererHost', $args);
            if(!$output->data->textyle_host_srl) {
                $args->textyle_host_srl = getNextSequence();
                $output = executeQuery('upgletyle.insertRefererHost', $args);
            } else {
                $args->textyle_host_srl = $output->data->textyle_host_srl;
                $output = executeQuery('upgletyle.updateRefererHost', $args);
            }
            if(!$output->toBool()) return;

            if(preg_match('/(query|q|search_keyword)=([^&]+)/i',$referer, $matches)) $args->link_word = trim($matches[2]);
            $args->link_word = detectUTF8($args->link_word, true);
            $args->referer_url = $referer;

            $output = executeQuery('upgletyle.getReferer', $args);
            if($output->data->textyle_referer_srl) {
                $uArgs->textyle_referer_srl = $output->data->textyle_referer_srl;
                return executeQuery('upgletyle.updateReferer', $uArgs);
            } else {
                $args->textyle_referer_srl = getNextSequence();
                return executeQuery('upgletyle.insertReferer', $args);
            }
        }

        function procUpgletyleToolImportPrepare() {
            $oImporterAdminController = &getAdminController('importer');
            $oImporterAdminController->procImporterAdminPreProcessing();

            if(in_array(strtolower('dispUpgletyleToolConfigData'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');

            $xml_file = Context::get('xml_file');
            if(!$xml_file || $xml_file == 'http://') return new BaseObject(-1,'msg_migration_file_is_null');

            $this->setError($oImporterAdminController->getError());
            $this->setMessage($oImporterAdminController->getMessage());
            $this->adds($oImporterAdminController->getVariables());
        }

        function procUpgletyleToolImport() {
            $oImporterAdminController = &getAdminController('importer');
            $oImporterAdminController->procImporterAdminImport();
            $this->setError($oImporterAdminController->getError());
            $this->setMessage($oImporterAdminController->getMessage());
            $this->adds($oImporterAdminController->getVariables());
        }

        function procUpgletyleInsertBlogApi() {
            if(in_array(strtolower('dispUpgletyleToolConfigBlogApi'),$this->custom_menu->hidden_menu)) return new BaseObject(-1,'msg_invalid_request');

            $msg = Context::getLang('msg_blogapi_registration');
            $vars = Context::getRequestVars();

            $vars->module_srl = $this->module_srl;
            $check_vars = array('blogapi_site_url', 'blogapi_site_title', 'blogapi_url', 'blogapi_user_id', 'blogapi_password');
            foreach($check_vars as $key => $val) {
                if(!$vars->{$val}) return new BaseObject(-1,$msg[$key]);
            }
            $output = $this->insertBlogApiService($vars);
            return $output;
        }

        function insertBlogApiService($vars){
            if(!preg_match('/^(http|https)/',$vars->blogapi_url)) $vars->blogapi_url = 'http://'.$vars->blogapi_url;

            if($vars->api_srl) {
                $output = executeQuery('upgletyle.getApiInfo',$vars);
                if($output->data->api_srl) return executeQuery('upgletyle.updateBlogAPI', $vars);
            }
            $vars->api_srl = getNextSequence();
            if(!isset($vars->blogapi_host_provider)) $vars->blogapi_host_provider = 0;
            return executeQuery('upgletyle.insertBlogAPI', $vars);
        }

        function procUpgletyleToggleEnableAPI() {
            $vars = new stdClass();
            $vars->api_srl = Context::get('api_srl');
            $vars->module_srl = $this->module_srl;
            $output = executeQuery('upgletyle.getApiInfo',$vars);
            if(!$output->data) return new BaseObject(-1,'msg_invalid_request');

            if($output->data->enable == 'Y') $vars->enable = 'N';
            else $vars->enable = 'Y';

            $output = executeQuery('upgletyle.updateEnableBlogAPI', $vars);
            if(!$output->toBool()) return $output;

            $this->add('enable', $vars->enable);
        }

        function procUpgletyleDeleteBlogApi() {
            $api_srl = Context::get('api_srl');
            if(!$api_srl) return new BaseObject(-1,'msg_invalid_request');

            $output = $this->deleteBlogApi($this->module_srl,$api_srl);
            return $output;
        }

        function deleteBlogApis($module_srl){
            $args = new stdClass();
            $args->module_srl = $module_srl;

            $output = executeQuery('upgletyle.deleteUpgletyleApis',$args);
            return $output;
        }

        function deleteBlogApi($module_srl,$api_srl){
            $args = new stdClass();
            $args->module_srl = $module_srl;
            $args->api_srl = $api_srl;

            $output = executeQuery('upgletyle.deleteUpgletyleApi',$args);
            return $output;
        }


        function procUpgletyleToolInit(){
            if(!$this->site_srl) return new BaseObject(-1,'msg_invalid_request');

            $oUpgletyleAdminController = &getAdminController('upgletyle');
            $output = $oUpgletyleAdminController->initUpgletyle($this->site_srl);
            return $output;
        }

		function procUpgletyleRequestExport(){
		    $args = new stdClass();
            if(!$this->site_srl) return new BaseObject(-1,'msg_invalid_request');

			$oUpgletyleAdminController = &getAdminController('upgletyle');
			$oUpgletyleAdminController->deleteExport($this->site_srl);

			$args->export_type = Context::get('export_type');
			if(!$args->export_type || $args->export_type!='xexml') $args->export_type='ttxml';

			$logged_info = Context::get('logged_info');
			$args->module_srl = $this->module_srl;
			$args->site_srl = $this->site_srl;
			$args->member_srl = $logged_info->member_srl;

			$output = executeQuery('upgletyle.insertExport',$args);
			return $output;
		}

		function procUpgletyleToolExtraMenuInsert(){
            $name = trim((string)Context::get('menu_name'));
            $mid = Context::get('menu_mid');
            $type = Context::get('insert_type') === 'module_page' ? 'module_page' : 'text_page';
            $service = $type === 'text_page' ? 'page' : Context::get('module_type');
            if(!$this->site_srl || $name === '' || !is_string($mid) || !isSiteID($mid) || !is_string($service)
                || !preg_match('/^[a-z][a-z0-9_]*$/D',$service) || in_array($service,array('homepage','upgletyle'),true))
                return new BaseObject(-1,'msg_invalid_request');

            $models = getModel('module');
            $config = getModel('upgletyle')->getModulePartConfig($this->module_srl);
            $info = $models->getModuleInfoXml($service);
            if(!$info || $info->category !== 'service' || empty($config->allow_service[$service])
                || $models->getModuleCount($this->site_srl,$service) >= $config->allow_service[$service])
                return new BaseObject(-1,'msg_module_count_exceed');
            $module = (object)array('site_srl'=>$this->site_srl,'mid'=>$mid,'browser_title'=>$name,'module'=>$service);
            if($service === 'page') $module->page_type = 'WIDGET';
            $modules = getController('module');
            $r = $modules->insertModule($module);
            if(!$r->toBool()) return $r;
            $id = $r->get('module_srl');
            if($type === 'text_page') {
                $document = (object)array('module_srl'=>$id,'title'=>$name,'content'=>Context::get('content'));
                $uploadTarget = Context::get('document_srl');
                if($uploadTarget) $document->document_srl = $uploadTarget;
                $r = getController('document')->insertDocument($document);
                if($r->toBool()) {
                    $module = $models->getModuleInfoByModuleSrl($id);
                    $module->content = '<img class="zbxe_widget_output" widget="widgetContent" document_srl="'.(int)$r->get('document_srl').'" />';
                    $r = $modules->updateModule($module);
                }
            }
            if($r->toBool()) {
                $menu = (object)array('name'=>$name,'type'=>$type,'site_srl'=>$this->site_srl,'module_srl'=>$id,'list_order'=>$id);
                $r = executeQuery('upgletyle.insertExtraMenu',$menu);
            }
            if(!$r->toBool()) $modules->onlyDeleteModule($id);
            return $r;
        }

        private function ownedExtraMenu($mid) {
            if(!$this->site_srl || !is_string($mid) || !isSiteID($mid)) return false;
            $module = getModel('module')->getModuleInfoByMid($mid,$this->site_srl);
            if(!$module || $module->site_srl != $this->site_srl || $module->module_srl == $this->module_srl) return false;
            $r = executeQuery('upgletyle.getExtraMenu',(object)array('module_srl'=>$module->module_srl,'site_srl'=>$this->site_srl));
            return $r->toBool() && $r->data ? $r->data : false;
        }

        function procUpgletyleToolExtraMenuUpdate() {
            $menu = $this->ownedExtraMenu(Context::get('menu_mid'));
            $name = trim((string)Context::get('menu_name'));
            if(!$menu || $name === '') return new BaseObject(-1,'msg_invalid_request');
            if($menu->type === 'text_page') {
                $module = getModel('module')->getModuleInfoByModuleSrl($menu->module_srl);
                $parser = new XeXmlParser();
                $xml = $parser->parse(trim($module->content));
                $id = isset($xml->img->attrs->document_srl) ? $xml->img->attrs->document_srl : 0;
                $document = getModel('document')->getDocument($id);
                if(!$document->isExists() || ($document->get('module_srl') != $module->module_srl && $document->get('module_srl') != $this->module_srl))
                    return new BaseObject(-1,'msg_invalid_request');
                $args = (object)array('module_srl'=>$document->get('module_srl'),'document_srl'=>$id,'title'=>$name,'content'=>Context::get('content'));
                $r = getController('document')->updateDocument($document,$args);
                if(!$r->toBool()) return $r;
            }
            return executeQuery('upgletyle.updateExtraMenuName',(object)array('module_srl'=>$menu->module_srl,'name'=>$name));
        }

        function procUpgletyleToolExtraMenuDelete() {
            $menu = $this->ownedExtraMenu(Context::get('menu_mid'));
            if(!$menu) return new BaseObject(-1,'msg_invalid_request');
            $r = getController('module')->deleteModule($menu->module_srl,$this->site_srl);
            return $r->toBool() ? executeQuery('upgletyle.deleteExtraMenu',$menu) : $r;
        }

        function procUpgletyleToolExtraMenuSort() {
            $mids = Context::get('menu_mids');
            if(!is_string($mids) || !$this->site_srl) return new BaseObject(-1,'msg_invalid_request');
            $items = array();
            foreach(explode(',',$mids) as $mid) {
                $menu = $this->ownedExtraMenu($mid);
                if(!$menu || isset($items[$mid])) return new BaseObject(-1,'msg_invalid_request');
                $items[$mid] = $menu;
            }
            $order = 0;
            foreach($items as $menu) {
                $menu->list_order = $order++;
                $r = executeQuery('upgletyle.updateExtraMenuListOrder',$menu);
                if(!$r->toBool()) return $r;
            }
            return new BaseObject();
        }

		function procUpgletyleToolLive(){
			$_SESSION['live'] = time();
		}

		function procUpgletylePluginConfigUpdate() {
            $plugin = Context::get('remote_module');
            $action = Context::get('remote_act');
            if(!VirtualSite::administrator(true) || !$this->isInstalledUpgletylePlugin($plugin)
                || !is_string($action) || !preg_match('/^proc[A-Za-z0-9_]+$/D',$action)) return new BaseObject(-1,'msg_not_permitted');
            $definition = getModel('module')->getModuleActionXml($plugin);
            $controller = getController($plugin);
            if(!isset($definition->action->$action) || $definition->action->$action->type !== 'controller'
                || !$controller || !is_callable(array($controller,$action))) return new BaseObject(-1,'msg_invalid_request');
            $output = $controller->$action();
            if($output instanceof BaseObject && !$output->toBool()) return $output;
            $this->setMessage('success_updated');
            $this->setRedirectUrl(getNotEncodedUrl('','vid',Context::get('vid'),'mid',$this->module_info->mid,'act','dispUpgletyleToolPluginConfig','plugin',$plugin));
        }

        function updateModuleSrlMinus($document_srl,$module_srl){
			$args = new stdClass();
			
			$args->document_srl = $document_srl;
			$args->module_srl = abs($module_srl) * -1;

            $output = executeQuery('upgletyle.updateDocumentModuleSrl',$args);
            return $output;
		}

    }
?>
