<?php

defined('_JEXEC') or die;

//use Joomla\CMS\Http\HttpFactory;

//use Joomla\CMS\Factory;
//use Joomla\CMS\HTML\HTMLHelper;
//use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Log\Log;
use Joomla\Event\SubscriberInterface;
use Joomla\Event\Event;

use Ovh\Api;

class PlgEventbookingsmsEbovhsms extends CMSPlugin implements SubscriberInterface

{
    public static function getSubscribedEvents(): array
    {
        return [
            'onEBSendingSMSReminder' => 'onEBSendingSMSReminder',
        ];
    }

	public function initLog() {
		Log::addLogger(
		       array(
				'text_file' => 'plgEventbookingOvhSms.log.'.date('Ymd').'.php',
				'text_entry_format' => '{DATE} {TIME} {CLIENTIP} {UID} {PRIORITY} {CATEGORY} {MESSAGE}' 
			),
            		Log::ALL & Log::DEBUG & ~Log::WARNING  //& ~Log::DEBUG //& ~Log::WARNING 
		   );
	}

    public function onEBSendingSMSReminder(Event $event)
    {
        $this->initLog();
        Log::add('PLUGIN REÇU Event='.json_encode($event), Log::DEBUG, __FUNCTION__);

        $rows = $event->getArgument('rows');
        Log::add('rows='.json_encode($rows), Log::DEBUG, __FUNCTION__);

        if (empty($rows) || !is_array($rows)) {
            Log::add('Aucune donnée reçue.', Log::WARNING, __FUNCTION__);
            return;
        }

        foreach ($rows as $row) {
            if (!empty($row->phone)) {
                $this->sendSMS([$this->sanitize($row->phone)], $row->sms_message);
            }
        }

        return true;
    }
	
/*
	public function onEBSendingSMSReminderOLD($rows)
	{

		self::initLog();
		Log::add('onEBSendingSMSReminder(rows)', Log::DEBUG, __FUNCTION__);


		if (!$this->params->get('api_key'))
		{
			return false;
		}

		foreach ($rows as $row)
		{
			if (!trim($row->phone))
			{
				continue;
			}
			
			$this->sendSMS([$this->sanitize($row->phone)], $row->sms_message);
		}

		// Return true to tell the system that SMS were successfully sent so that it could update sms sending status for registrants
		return true;
	}
*/

	/**
	 * Method to send SMS messages
	 *
	 * @param   array   $phones
	 * @param   string  $smsMessage
	 * @param   string  $sender
	 */
	private function sendSMS($phones, $smsMessage)
	{
		self::initLog();
		Log::add('', Log::DEBUG, __FUNCTION__);

		$endpoint = 'ovh-eu';
		$applicationKey = $this->params->get('api_key');
		$applicationSecret = $this->params->get('api_secret');
		$consumer_key = $this->params->get('consumer_key');
		$sender = $this->params->get('sender');
		$serviceName = $this->params->get('serviceName','');

		$ovh = new Api(    $applicationKey,
				    $applicationSecret,
				    $endpoint,
				    $consumer_key);

		if ($ovh) {
			Log::add('Connexion OVH ok', Log::DEBUG, __FUNCTION__);

			$smsServices = $ovh->get('/sms/');
			foreach ($smsServices as $smsService) { 
				Log::add('smsService available : ' . $smsService, Log::INFO, __FUNCTION__);
			}

			//$virtualNumbers = null;
			//$virtualNumbers = $ovh->get("/sms/virtualNumbers");

			if ($smsServices)
			{
				if ( !$serviceName ) {	
					$serviceName = $smsServices[0];
					Log::add('param serviceName not defined, we use the first available '.$serviceName  , Log::INFO, __FUNCTION__);
				} else {
					Log::add('param serviceName defined, we use '.$serviceName  , Log::INFO, __FUNCTION__);
				}

				//$pendingSms = $ovh->get("/sms/" . $serviceName . "/jobs");
				//$smslist = null;//$ovh->get("/sms/" . $serviceName . "/outgoing");

				//verification of the sender
				//$sender_verif = $ovh->get("/sms/" . $serviceName . "/senders/"  . $sender);//TODO
				//Log::add('from '.json_encode($sender_verif) , Log::INFO, __FUNCTION__);

				$ret = $this->sendSmsOvh($ovh, $serviceName, $sender, $smsMessage, $phones);
				if (!$ret){
					Log::add('Error sending SMS'.json_encode($smsMessage) , Log::ERROR, __FUNCTION__);
					Log::add('Error sending SMS'.json_encode($phones) , Log::ERROR, __FUNCTION__);
				}
				else {
					Log::add('sending SMS by '.$serviceName , Log::INFO, __FUNCTION__);
					Log::add('from '.$sender , Log::INFO, __FUNCTION__);
					Log::add('* '.$smsMessage , Log::INFO, __FUNCTION__);
					Log::add('* '.json_encode($phones) , Log::INFO, __FUNCTION__);
				}
			}

		} else {
			Log::add('Connexion API OVH', Log::ERROR, __FUNCTION__);
		}

	}//sendSMS().

    private function sendSmsOvh (Api $ovh, string $serviceName, string $sender, string $messageText, $receivers)
    {
	self::initLog();
	Log::add('', Log::DEBUG, __FUNCTION__);

	$content = (object) array(
	    "charset"=> "UTF-8",
	    "class"=> "phoneDisplay",
	    "coding"=> "7bit",
	    "message"=> $messageText,
	    "noStopClause"=> false,
	    "priority"=> "high",
	    "receivers"=> $receivers,
	    "senderForResponse"=> false,
	    "sender" => $sender, 
	    "validityPeriod"=> 2880
	);

	Log::add( 'content=' . json_encode($content), Log::DEBUG, __FUNCTION__);
	$resultPostJob = $ovh->post('/sms/'. $serviceName . '/jobs', $content);
	Log::add( 'result=' . json_encode($resultPostJob), Log::DEBUG, __FUNCTION__);

	$smsJobs = $ovh->get('/sms/'. $serviceName . '/jobs');
	Log::add( json_encode($smsJobs), Log::DEBUG, __FUNCTION__);

	return true;
	//TODO return if ok

    } // sendSmsOvh().

	/**
	 * Helper method used to sanitize phone numbers.
	 *
	 * @param   string  $phone  The phone number to sanitize.
	 *
	 * @return    string    The cleansed number.
	 */
	protected function sanitize($phone)
	{
		$phone = trim(str_replace(' ', '', $phone));

		if (substr($phone, 0, 1) != '+')
		{
			if (substr($phone, 0, 2) == '00')
			{
				$phone = '+' . substr($phone, 2);
			}
			else
			{
				$phone = $this->params->get('prefix') . $phone;
			}
		}

		return $phone;
	}

}//end_class.


