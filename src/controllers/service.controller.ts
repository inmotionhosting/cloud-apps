import httpStatus from 'http-status';
import { AppService } from '../services';

/**
 * @class ServiceController
 * @description Service Controller
 */
export class ServiceController {

	/**
	 * Create a new service.
	 *
	 * @param {any} req test
	 * @param {any} res test
	 */
	public async create ( req, res ) {
		const app = await new AppService().createApp();
		res.status( httpStatus.CREATED ).send( app );
	}
}
