<?php
/**
 * MyBB 1.8 Merge System
 * Copyright 2014 MyBB Group, All Rights Reserved
 *
 * Website: http://www.mybb.com
 * License: http://www.mybb.com/download/merge-system/license/
 */

// Disallow direct access to this file for security reasons
if(!defined("IN_MYBB"))
{
	die("Direct initialization of this file is not allowed.<br /><br />Please make sure IN_MYBB is defined.");
}

class VANILLA_Converter_Module_Users extends Converter_Module_Users {

	var $settings = array(
		'friendly_name' => 'users',
		'progress_column' => 'UserID',
		'encode_table' => 'user',
		'postnum_column' => 'CountDiscussions',
		'username_column' => 'Name',
		'email_column' => 'Email',
		'default_per_screen' => 1000,
	);

	var $get_private_messages_cache = array();

	function import()
	{
		global $import_session;

		// Get members
		$query = $this->old_db->query("
			SELECT u.*, GROUP_CONCAT(g.RoleID) as usergroups
			FROM ".OLD_TABLE_PREFIX."user u
			LEFT JOIN ".OLD_TABLE_PREFIX."userrole g ON(g.UserID=u.UserID)
			WHERE (u.Name IS NULL OR u.Name != 'System') AND u.Deleted=0
			GROUP BY u.UserID
			ORDER BY u.UserID
			LIMIT {$this->trackers['start_users']}, {$import_session['users_per_screen']}
		");
		while($user = $this->old_db->fetch_array($query))
		{
			$this->insert($user);
		}
	}

	public function check_for_duplicates(&$user)
	{
		global $db;

		if(trim((string)$user['Name']) !== '')
		{
			return parent::check_for_duplicates($user);
		}

		// A generated name isn't evidence of a matching account, even if both emails are empty.
		$base = 'MergedUser'.(int)$user['UserID'];
		$suffix = 0;
		do
		{
			$user['Name'] = $base.($suffix ? '_'.$suffix : '');
			$query = $db->simple_select("users", "uid", "username='".$db->escape_string($user['Name'])."'", array('limit' => 1));
			$taken = $db->num_rows($query);
			$db->free_result($query);
			if(!$taken)
			{
				// A real Vanilla username may still be waiting on a later page.
				$query = $this->old_db->simple_select("user", "UserID", "Name='".$this->old_db->escape_string($user['Name'])."'", array('limit' => 1));
				$taken = $this->old_db->num_rows($query);
				$this->old_db->free_result($query);
			}
			++$suffix;
		}
		while($taken);

		return true;
	}

	function convert_data($data)
	{
		$insert_data = array();

		// Vanilla values
		// Vanilla doesn't have a primary usergroup - we're simply using the first and remove it from additionalgroups
		$groups = explode(',', $data['usergroups']);
		$insert_data['usergroup'] = $this->board->get_gid($groups[0]);
		$insert_data['additionalgroups'] = $this->board->get_group_id($groups, $insert_data['usergroup']);

		$insert_data['import_usergroup'] = $groups[0];
		$insert_data['import_additionalgroups'] = $data['usergroups'];
		$insert_data['import_uid'] = $data['UserID'];
		$insert_data['username'] = encode_to_utf8($data['Name'], "user", "users");
		$insert_data['email'] = $data['Email'];
		$insert_data['regdate'] = strtotime($data['DateInserted']);
		$insert_data['lastactive'] = strtotime($data['DateLastActive']);
		$insert_data['lastvisit'] = $insert_data['lastactive'];

		$birthday = strtotime($data['DateOfBirth']);
		$insert_data['birthday'] = date("j-n-Y", $birthday);
		$insert_data['hideemail'] = !$data['ShowEmail'];
		$insert_data['timezone'] = $data['HourOffset'];
		$insert_data['regip'] = my_inet_pton($data['InsertIPAddress']);
		$insert_data['lastip'] = my_inet_pton($data['LastIPAddress']);
		$insert_data['unreadpms'] = $data['CountUnreadConversations'];
		if($data['HashMethod'] == "Vanilla")
		{
			$insert_data['passwordconvert'] = $data['Password'];
			$insert_data['passwordconverttype'] = 'vanilla';
		}
		$insert_data['loginkey'] = generate_loginkey();

		return $insert_data;
	}

	function fetch_total()
	{
		global $import_session;

		// Get number of members
		if(!isset($import_session['total_users']))
		{
			$query = $this->old_db->simple_select("user", "COUNT(*) as count", "(Name IS NULL OR Name != 'System') AND Deleted = 0");
			$import_session['total_users'] = $this->old_db->fetch_field($query, 'count');
			$this->old_db->free_result($query);
		}

		return $import_session['total_users'];
	}
}

